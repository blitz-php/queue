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
 * Commande console `queue:resume` : reprend le prélèvement de jobs sur une file en pause.
 */
class Resume extends Command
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
    protected string $name = 'queue:resume';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Reprend l\'exécution d\'une file d\'attente mise en pause.';

    /**
     * {@inheritDoc}
     */
    protected array $arguments = [
        'connection' => ['Nom de la connexion de file'],
    ];

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--queue' => ['Nom de la file à reprendre'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $connection = (string) ($this->argument('connection') ?: config('queue.default', 'database'));
        $queue      = (string) ($this->option('queue') ?: config("queue.connections.{$connection}.queue", 'default'));

        service('queue')->resume($connection, $queue);

        $this->eol()->badge()->successFull(sprintf('La file [%s] (%s) a été reprise.', $queue, $connection));

        return EXIT_SUCCESS;
    }
}
