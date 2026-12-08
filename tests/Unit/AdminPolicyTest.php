<?php

declare(strict_types=1);

use FlowBalance\Identity\Domain\AdminPolicy;
use PHPUnit\Framework\TestCase;

final class AdminPolicyTest extends TestCase
{
    public function testMatchesNormalizedAddresses(): void
    {
        $policy = new AdminPolicy(['ana@ejemplo.com']);
        self::assertTrue($policy->isAdmin(' Ana@Ejemplo.com '));
        self::assertFalse($policy->isAdmin('otra@ejemplo.com'));
    }

    public function testEmptyListAdmitsNobody(): void
    {
        self::assertFalse((new AdminPolicy([]))->isAdmin('ana@ejemplo.com'));
        self::assertFalse((new AdminPolicy(['']))->isAdmin(''));
    }
}
