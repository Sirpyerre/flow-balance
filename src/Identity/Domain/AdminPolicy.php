<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Domain;

/** Decides who may use the admin panel. Fails closed: an empty list admits nobody. */
final readonly class AdminPolicy
{
    /** @param list<string> $adminEmails already normalized */
    public function __construct(private array $adminEmails) {}

    public function isAdmin(string $email): bool
    {
        $normalized = EmailAddress::normalize($email);
        return $normalized !== '' && in_array($normalized, $this->adminEmails, true);
    }
}
