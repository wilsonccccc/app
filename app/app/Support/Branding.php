<?php

namespace App\Support;

use App\Models\Space;
use Illuminate\Support\Facades\Storage;

/**
 * The brand a client-facing report is presented under, resolved from a space.
 *
 * One brand per organization, worn by every client space it owns. A per-space
 * override existed briefly and was dropped: the brand on a client report is the
 * agency's, an agency has one, and a second tier bought a rare case at the cost
 * of a merge rule, a second settings surface and a column on every space.
 *
 * It is not snapshotted onto the report, so re-branding updates every link
 * already sitting in a client's inbox.
 *
 * The name is the one field read from a real column rather than the blob:
 * `organizations.name` already exists and was, until this feature, a hardcoded
 * 'Acme' nobody could edit.
 */
final readonly class Branding
{
    public const DEFAULT_ACCENT = '#4f46e5';

    public function __construct(
        public string $name,
        public ?string $logo,
        public string $accent,
        public ?string $footer,
        public bool $hideZilfu,
    ) {}

    /**
     * The brand a space's reports are presented under — its organization's,
     * over the defaults.
     *
     * Taken through the space rather than the organization directly because
     * that is what every caller holds, and because the report is always about
     * one client even when the brand is not.
     */
    public static function for(Space $space): self
    {
        $organization = $space->organization;
        $branding = $organization?->branding ?? [];

        return new self(
            name: self::string($organization?->name) ?? config('app.name'),
            logo: self::string($branding['logo'] ?? null),
            accent: self::string($branding['accent'] ?? null) ?? self::DEFAULT_ACCENT,
            footer: self::string($branding['footer'] ?? null),
            hideZilfu: (bool) ($branding['hide_zilfu'] ?? false),
        );
    }

    /**
     * The public URL of the logo, or null when none is set.
     *
     * The stored value is an S3 key rather than a URL so the bucket can move
     * without rewriting every organization's blob — the same shape
     * `BioPage::avatar` uses.
     */
    public function logoUrl(): ?string
    {
        return self::urlFor($this->logo);
    }

    /**
     * The public URL of a stored logo key, for the settings forms that hold a
     * raw blob rather than a resolved brand.
     */
    public static function urlFor(mixed $path): ?string
    {
        return is_string($path) && $path !== '' ? Storage::disk('s3')->url($path) : null;
    }

    /**
     * @return array{name: string, logo: string|null, logo_url: string|null, accent: string, footer: string|null, hide_zilfu: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'logo' => $this->logo,
            'logo_url' => $this->logoUrl(),
            'accent' => $this->accent,
            'footer' => $this->footer,
            'hide_zilfu' => $this->hideZilfu,
        ];
    }

    /**
     * A blank string is not a value.
     *
     * Clearing a field in the settings form posts `""`, and treating that as
     * set would print an empty brand name where the fallback belongs.
     */
    private static function string(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
