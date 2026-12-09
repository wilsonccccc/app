<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('oauth:refresh')->daily();
Schedule::command('posts:schedule')->everyMinute();
Schedule::command('posts:send-failure-digests')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('comments:schedule')->everyMinute();
Schedule::command('platforms:poll-status')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('inbox:sync')->hourly();
Schedule::command('posts:repair-tiktok-ids')->everyFourHours();
Schedule::command('analytics:fetch')->everyFourHours();
Schedule::command('analytics:prune-snapshots')->weekly();
Schedule::command('posts:import-recent')->daily();
Schedule::command('posts:repair-facebook-ids')->daily();
Schedule::command('posts:prune-imported')->daily();
Schedule::command('media:prune-objects')->daily();
Schedule::command('model:prune')->daily();
Schedule::command('queue:prune-failed', ['--hours' => 2160])->daily();
Schedule::command('users:prune-inactive')->daily()->withoutOverlapping();
Schedule::command('team-memberships:reconcile')->everyMinute()->withoutOverlapping();
Schedule::command('trials:reconcile')->daily()->withoutOverlapping();
