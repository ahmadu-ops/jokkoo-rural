<?php

use Illuminate\Support\Facades\Schedule;

// Rappel et escalade des dossiers sans suite, chaque minute. Les délais réels viennent de
// RAPPEL_JOURS, ESCALADE_JOURS et DEMO_TIME_SCALE ; ESCALADE_ACTIVE=false suspend l'exécution.
Schedule::command('signalements:escalade')->everyMinute()->withoutOverlapping(10);
