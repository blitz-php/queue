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
 * Commande console `queue:pause` : met en pause le prélèvement de jobs sur une file.
 */
class Pause extends Command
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
    protected string $name = 'queue:pause';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Met en pause une file d\'attente (pour une durée optionnelle en secondes).';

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
        '--queue'    => ['Nom de la file à mettre en pause'],
        '--duration' => ['Durée de la pause en secondes (0 = indéfini)', 0],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $connection = (string) ($this->argument('connection') ?: config('queue.default', 'database'));
        $queue      = (string) ($this->option('queue') ?: config("queue.connections.{$connection}.queue", 'default'));
        $duration   = $this->option('duration', 0);

        if (! is_numeric($duration) || (int) $duration < 0) {
            $this->eol()->badge()->errorFull("L'option --duration doit être un entier positif ou nul.");

            return EXIT_ERROR;
        }

        $duration = (int) $duration;
        $manager  = service('queue');

        if ($duration > 0) {
            $manager->pauseFor($connection, $queue, $duration);
            $this->eol()->badge()->successFull(sprintf('La file [%s] (%s) est en pause pour %d seconde(s).', $queue, $connection, $duration));
        } else {
            $manager->pause($connection, $queue);
            $this->eol()->badge()->successFull(sprintf('La file [%s] (%s) a été mise en pause.', $queue, $connection));
        }

        return EXIT_SUCCESS;
    }
}
