<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Application\Dashboard;

use Academy\Application\Dashboard\LearnerGreeting;
use Academy\Domain\Identity\LearnerProfile;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class LearnerGreetingTest extends TestCase
{
    public function testPrefersPreferredDisplayNameOverFirstName(): void
    {
        $profile = $this->profile(firstName: 'Ananya', preferredDisplayName: 'Sneha');

        self::assertSame('Sneha', LearnerGreeting::displayName($profile));
        $greeting = LearnerGreeting::forProfile(
            $profile,
            new DateTimeImmutable('2026-12-05 02:30:00', new DateTimeZone('UTC')),
        );
        self::assertSame('Good morning, Sneha', $greeting['headline']);
    }

    public function testFallsBackToFirstName(): void
    {
        $profile = $this->profile(firstName: 'Ananya', preferredDisplayName: null);

        self::assertSame('Ananya', LearnerGreeting::displayName($profile));
    }

    public function testAfternoonGreetingWithoutName(): void
    {
        $greeting = LearnerGreeting::forProfile(
            null,
            new DateTimeImmutable('2026-12-05 09:00:00', new DateTimeZone('UTC')),
        );

        self::assertSame('Good afternoon', $greeting['headline']);
        self::assertNull($greeting['displayName']);
    }

    private function profile(?string $firstName, ?string $preferredDisplayName): LearnerProfile
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return new LearnerProfile(
            learnerProfileId: 1,
            userId: 1,
            firstName: $firstName,
            middleName: null,
            lastName: null,
            preferredDisplayName: $preferredDisplayName,
            certificateName: null,
            certificateNameConfirmed: false,
            dateOfBirth: null,
            gender: null,
            nationality: null,
            addressLine1: null,
            addressLine2: null,
            city: null,
            state: null,
            postalCode: null,
            country: null,
            alternateMobile: null,
            profession: null,
            speciality: null,
            currentDesignation: null,
            organizationName: null,
            yearsOfExperience: null,
            medicalCouncilName: null,
            medicalCouncilRegistrationNumber: null,
            medicalCouncilRegistrationState: null,
            registrationValidFrom: null,
            registrationValidUntil: null,
            rowVersion: 1,
            createdAt: $now,
            updatedAt: $now,
        );
    }
}
