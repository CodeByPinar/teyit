<?php
declare(strict_types=1);

namespace Teyit;

/** Deneme amaçlı içe aktarmayı geri aldırmak için fırlatılır; sonucu taşır. */
final class Preview extends \RuntimeException
{
    public function __construct(public readonly array $result)
    {
        parent::__construct('Önizleme');
    }
}
