<?php

use App\Services\Messaging\CampaignRunner;
use Illuminate\Support\Facades\Schedule;

// Starts scheduled bulk sends and releases the next batch of running ones.
Schedule::call(fn () => app(CampaignRunner::class)->tick())->name('campaigns:tick')->everyFiveMinutes()->withoutOverlapping();
