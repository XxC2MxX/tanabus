<?php
declare(strict_types=1);

namespace TanaBus\Controller;

/** Erreurs de validation par champ (renvoyées en 422). */
final class ValidationException extends \RuntimeException
{
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Données invalides.');
    }
}
