<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use RuntimeException;

/**
 * The member is not eligible for a certificate; the message is safe to show to users.
 */
class CertificateUnavailableException extends RuntimeException
{
    /** Paying would solve it, and this person is the one who pays. */
    public bool $canRenew = false;

    public static function licenseExpired(?CarbonInterface $expiredAt): self
    {
        return new self($expiredAt
            ? "A certificate cannot be issued: the license expired on {$expiredAt->toFormattedDateString()}."
            : 'A certificate cannot be issued: the license has expired.');
    }

    /**
     * No copy of the license on file and staff have not verified the license (LicenseCopyNotice).
     */
    public static function licenseCopyMissing(): self
    {
        return new self('A certificate cannot be issued until a copy of the license is on file. Upload it under License documents.');
    }

    public static function membershipInactive(bool $canRenew = true): self
    {
        $exception = new self($canRenew
            ? 'A certificate cannot be issued while the membership is inactive. Please settle the outstanding membership dues.'
            : "A certificate cannot be issued while the membership is inactive. Your agency principal can renew the agency's membership.");
        $exception->canRenew = $canRenew;

        return $exception;
    }

    /**
     * The date the certificate would print as "Valid through" has passed. Agency people other than
     * the principal cannot renew it themselves.
     */
    public static function periodEnded(bool $canRenew = true): self
    {
        $exception = new self($canRenew
            ? 'Your membership period has ended — renew to get your certificate.'
            : "Your agency's membership period has ended. Your agency principal can renew it.");
        $exception->canRenew = $canRenew;

        return $exception;
    }

    /**
     * @param  list<string>  $fields  Human-readable field names.
     */
    public static function missingFields(array $fields): self
    {
        return new self('A certificate cannot be issued until the profile is complete. Missing: '.implode(', ', $fields).'.');
    }
}
