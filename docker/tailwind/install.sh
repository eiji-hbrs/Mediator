#!/bin/sh
# Télécharge le binaire autonome Tailwind CSS et vérifie sa SHA-256 AVANT toute exécution.
# Usage : docker/tailwind/install.sh v3.4.19 [racine du projet]
# L'empreinte attendue est épinglée dans le dépôt (docker/tailwind/tailwindcss-<version>-linux-x64.sha256),
# elle n'est PAS lue depuis le serveur de téléchargement. Le binaire est placé là où
# symfonycasts/tailwind-bundle le cherche (var/tailwind/<version>/) : il ne le retélécharge alors pas.
# Mise à jour de version : voir docs/devops/ (changer binary_version, ce script, l'empreinte).
set -eu

version="${1:?version requise, ex. v3.4.19}"
root="${2:-.}"
here="$(cd "$(dirname "$0")" && pwd)"
pin="$here/tailwindcss-${version}-linux-x64.sha256"
name="tailwindcss-linux-x64"
dest="$root/var/tailwind/$version"

[ -f "$pin" ] || { echo "Empreinte non épinglée pour $version : $pin introuvable." >&2; exit 1; }
mkdir -p "$dest"

# Déjà présent (cache CI, volume de dev) et conforme : rien à faire.
if [ -f "$dest/$name" ] && (cd "$dest" && sha256sum -c "$pin" >/dev/null 2>&1); then
    echo "Tailwind $version déjà présent et vérifié."
    exit 0
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
curl -fsSL --retry 3 -o "$tmp/$name" "https://github.com/tailwindlabs/tailwindcss/releases/download/${version}/${name}"
(cd "$tmp" && sha256sum -c "$pin") || { echo "Empreinte SHA-256 incorrecte : binaire rejeté." >&2; exit 1; }
chmod 755 "$tmp/$name"
mv "$tmp/$name" "$dest/$name"
echo "Tailwind $version installé et vérifié."
