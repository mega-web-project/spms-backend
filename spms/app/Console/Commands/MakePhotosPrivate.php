<?php

namespace App\Console\Commands;

use App\Models\Drivers;
use App\Models\Inspection;
use App\Models\Vehicles;
use App\Models\Visitors;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Photos uploaded before they were stored privately are still public. Run this once
 * after deploying. It is safe to run again.
 */
class MakePhotosPrivate extends Command
{
    protected $signature = 'photos:make-private';

    protected $description = 'Remove public access from every stored photo.';

    public function handle(): int
    {
        $done = 0;
        $failed = 0;

        foreach ([Drivers::withTrashed(), Vehicles::withTrashed(), Visitors::query(), Inspection::query()] as $query) {
            foreach ($query->whereNotNull('image')->where('image', '!=', '')->lazyById() as $record) {
                if ($this->makePrivate($record->image)) {
                    $done++;
                } else {
                    $failed++;
                    $this->warn("Could not change: {$record->image}");
                }
            }
        }

        $this->info("Photos made private: {$done}. Failed: {$failed}.");

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    private function makePrivate(string $path): bool
    {
        try {
            return (bool) Storage::disk('s3')->setVisibility($path, 'private');
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
