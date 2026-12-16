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
use Throwable;

/**
 * Commande console `queue:clear` : supprime tous les jobs d'une file d'attente.
 */
class Clear extends Command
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
    protected string $name = 'queue:clear';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Supprime tous les jobs en attente de la file spécifiée.';

    /**
     * {@inheritDoc}
     */
    protected array $arguments = [
        'connection' => ['Nom de la connexion de file à vider'],
    ];

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--queue'    => ['Nom de la file à vider'],
        '-f|--force' => ['Force le vidage sans demander de confirmation'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $connection = (string) ($this->argument('connection') ?: config('queue.default', 'database'));
        $queue      = (string) ($this->option('queue') ?: config("queue.connections.{$connection}.queue", 'default'));
        $force      = (bool) $this->option('force');

        if (! $force && ! $this->confirm(sprintf('Êtes-vous sûr de vouloir vider la file [%s] de la connexion [%s] ?', $queue, $connection))) {
            $this->fail('Vidage de la file annulé.')->eol();

            return EXIT_ERROR;
        }

        try {
            $deleted = service('queue')->driver($connection)->clear($queue);

            if ($deleted === false) {
                $this->eol()->badge()->errorFull(sprintf('Impossible de vider la file [%s] sur la connexion [%s].', $queue, $connection));

                return EXIT_ERROR;
            }

            if (is_int($deleted)) {
                $this->eol()->badge()->successFull(sprintf(
                    '%d job%s supprimé%s de la file [%s] (%s).',
                    $deleted,
                    $deleted > 1 ? 's' : '',
                    $deleted > 1 ? 's' : '',
                    $queue,
                    $connection,
                ));
            } else {
                $this->eol()->badge()->successFull(sprintf(
                    'La file [%s] sur la connexion [%s] a été vidée.',
                    $queue,
                    $connection,
                ));
            }

            return EXIT_SUCCESS;
        } catch (Throwable $e) {
            $this->eol()->badge()->errorFull('Erreur lors du vidage de la file : ' . $e->getMessage());

            return EXIT_ERROR;
        }
    }
}
