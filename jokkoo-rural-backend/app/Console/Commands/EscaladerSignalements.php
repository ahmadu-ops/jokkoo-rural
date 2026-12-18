<?php

namespace App\Console\Commands;

use App\Services\EscaladeService;
use Illuminate\Console\Command;

class EscaladerSignalements extends Command
{
    protected $signature = 'signalements:escalade {--dry-run : Affiche ce qui serait fait, sans rien modifier} {--force : Ignore ESCALADE_ACTIVE}';
    protected $description = 'Rappelle (2 j) puis escalade (5 j) les signalements sans suite';

    public function handle(EscaladeService $service): int
    {
        if (! config('jokkoo.escalade_active') && ! $this->option('force')) {
            $this->info('Escalade désactivée (ESCALADE_ACTIVE=false).');

            return self::SUCCESS;
        }

        $r = $service->executer((bool) $this->option('dry-run'));
        $this->info(count($r['rappels']).' rappel(s), '.count($r['escalades']).' escalade(s)'.($this->option('dry-run') ? ' (simulation)' : '').'.');
        foreach ($r['rappels'] as $c) {
            $this->line("  rappel    $c");
        }
        foreach ($r['escalades'] as $c) {
            $this->line("  escalade  $c");
        }

        return self::SUCCESS;
    }
}
