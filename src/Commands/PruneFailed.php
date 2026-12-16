<?php

/**
 * This file is part of BlitzPHP Queue.
 *
 * (c) 2026 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Queue\Commands;

use BlitzPHP\Cli\Console\Command;
use BlitzPHP\Queue\Failed\PrunableFailedJobProvider;
use BlitzPHP\Utilities\Date;

/**
 * Commande console `queue:prune-failed` : purge les jobs échoués expirés.
 */
class PruneFailed extends Command
{
    /**
     * {@inheritDoc}
     */
    protected string $group = 'Queue';

    /**
     * {@inheritDoc}
     */
    protected string $service = "Service de file d'attente";

    /**
     * {@inheritDoc}
     */
    protected string $name = 'queue:prune-failed';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Purge les entrées obsolètes de la table des jobs échoués.';

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--hours' => ['Nombre d\'heures de rétention des jobs échoués (défaut : 24)', 24],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $hours = $this->option('hours', 24);

        if (! is_numeric($hours) || (int) $hours < 0) {
            $this->eol()->badge()->errorFull("L'option --hours doit être un entier positif ou nul.");

            return EXIT_ERROR;
        }

        $failer = service('queueFailer');

        if (! $failer instanceof PrunableFailedJobProvider) {
            $this->eol()->badge()->errorFull(sprintf(
                'Le fournisseur de jobs échoués [%s] ne prend pas en charge la purge.',
                $failer::class,
            ));

            return EXIT_ERROR;
        }

        $deleted = $failer->prune(Date::now()->subHours((int) $hours));

        $this->eol()->badge()->successFull(sprintf(
            '%d entrée%s obsolète%s supprimée%s des jobs échoués.',
            $deleted,
            $deleted > 1 ? 's' : '',
            $deleted > 1 ? 's' : '',
            $deleted > 1 ? 's' : '',
        ));

        return EXIT_SUCCESS;
    }
}
