<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tani99:backup')->dailyAt(config('tani99.backup.jam'))->withoutOverlapping(120);
