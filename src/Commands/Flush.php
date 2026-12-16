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

/**
 * Commande console `queue:flush` : supprime tous les jobs échoués enregistrés.
 */
class Flush extends Command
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
    protected string $name = 'queue:flush';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Supprime tous les jobs échoués du stockage.';

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--hours'    => ['Supprime uniquement les jobs échoués datant de plus de N heures'],
        '-f|--force' => ['Force la suppression sans demander de confirmation'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $hours = $this->option('hours');
        $force = (bool) $this->option('force');

        if ($hours !== null && $hours !== '' && (! is_numeric($hours) || (int) $hours < 0)) {
            $this->eol()->badge()->errorFull("L'option --hours doit être un entier positif ou nul.");

            return EXIT_ERROR;
        }

        $hoursInt = ($hours !== null && $hours !== '') ? (int) $hours : null;

        if (! $force) {
            $prompt = $hoursInt === null
                ? 'Êtes-vous sûr de vouloir supprimer TOUS les jobs échoués ?'
                : sprintf('Êtes-vous sûr de vouloir supprimer les jobs échoués datant de plus de %d heure(s) ?', $hoursInt);

            if (! $this->confirm($prompt)) {
                $this->fail('Suppression des jobs échoués annulée.')->eol();

                return EXIT_ERROR;
            }
        }

        service('queueFailer')->flush($hoursInt);

        $message = $hoursInt === null
            ? 'Tous les jobs échoués ont été supprimés avec succès.'
            : sprintf('Les jobs échoués datant de plus de %d heure(s) ont été supprimés.', $hoursInt);

        $this->eol()->badge()->successFull($message);

        return EXIT_SUCCESS;
    }
}
