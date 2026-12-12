<?php

namespace App\Services\Import;

use App\Contracts\ImportDriver;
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
     * The platforms earlier posts can be imported from.
     *
     * @return array<int, string>
     */
    public function supported(): array
    {
        return array_keys($this->drivers);
    }
}
