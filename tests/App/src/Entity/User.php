<?php

declare(strict_types=1);

namespace App\Entity;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * A project's user with a UUID and groups (in a real project a Doctrine entity).
 */
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /**
     * @param non-empty-string $email
     * @param list<string>     $roles
     * @param list<Group>      $groups
     */
    public function __construct(
        private Uuid $id,
        private string $email,
        private array $roles = ['ROLE_USER'],
        private array $groups = [],
    ) {
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    /**
     * @return list<Group>
     */
    public function getGroups(): array
    {
        return $this->groups;
    }

    public function getPassword(): string
    {
        // the tests log in with the identifier as the password (plaintext hasher)
        return $this->email;
    }

    public function eraseCredentials(): void
    {
    }
}
