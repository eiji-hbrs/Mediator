<?php

declare(strict_types=1);

namespace App\Twig;

use App\Controller\Admin\OrderTransitionController;
use Twig\Attribute\AsTwigFunction;

/** Expose aux gabarits du back-office l'identifiant du jeton CSRF des transitions (source unique : le contrôleur). */
final class AdminExtension
{
    #[AsTwigFunction('admin_transition_token_id')]
    public function transitionTokenId(string $transition, string $orderId): string
    {
        return OrderTransitionController::tokenId($transition, $orderId);
    }
}
