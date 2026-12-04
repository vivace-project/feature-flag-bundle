<?php

declare(strict_types=1);

namespace App\Entity;

/**
 * A group (team, client, tenant ...) of the project; in a real project a Doctrine entity.
 */
class Group
{
    public function __construct(
        private string $code,
    ) {
    }

    public function getCode(): string
    {
        return $this->code;
    }
}
