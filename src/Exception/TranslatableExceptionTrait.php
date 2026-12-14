<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/** Implémentation commune de TranslatableExceptionInterface (message traduisible facultatif). */
trait TranslatableExceptionTrait
{
    private ?TranslatableMessage $translatableMessage = null;

    public function __construct(string $message = '', ?TranslatableMessage $translatableMessage = null, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->translatableMessage = $translatableMessage;
    }

    /** Message traduisible ; à défaut, le message technique sert de clé (il s'affichera tel quel). */
    public function getTranslatableMessage(): TranslatableMessage
    {
        return $this->translatableMessage ?? new TranslatableMessage($this->getMessage());
    }
}
