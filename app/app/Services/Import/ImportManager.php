<?php

namespace App\Services\Import;

use App\Contracts\ImportDriver;
use App\Models\Account;
use App\Services\Import\Drivers\FacebookImportDriver;
use App\Services\Import\Drivers\InstagramImportDriver;
use App\Services\Import\Drivers\ThreadsImportDriver;

class ImportManager
{
    /** @var array<string, class-string<ImportDriver>> */
    protected array $drivers = [
        'threads' => ThreadsImportDriver::class,
        'instagram' => InstagramImportDriver::class,
        'facebook' => FacebookImportDriver::class,
    ];

    public function driver(string $social): ImportDriver
    {
        if (! isset($this->drivers[$social])) {
            throw new \InvalidArgumentException("Unsupported import driver: {$social}");
        }

        return app($this->drivers[$social]);
    }

    /**
     * All registered drivers, regardless of rollout state.
     *
     * @return array<int, string>
     */
    public function registered(): array
    {
        return array_keys($this->drivers);
    }

    /**
     * The drivers that are both registered and enabled for rollout.
     *
     * @return array<int, string>
     */
    public function supported(): array
    {
        return array_values(array_intersect(
            $this->registered(),
            config('import.enabled', $this->registered()),
        ));
    }

    /**
     * Whether imports run for this account. A registered driver disabled for
     * rollout still works for app-owner accounts, since the app owner holds
     * unapproved platform permissions as a developer/tester during App Review.
     */
    public function enabledFor(Account $account): bool
    {
        if (! isset($this->drivers[$account->social])) {
            return false;
        }

        return in_array($account->social, $this->supported(), true)
            || (bool) $account->space?->user?->isAppOwner();
    }
}
