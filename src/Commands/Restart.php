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
use BlitzPHP\Queue\Worker;

/**
 * Commande console `queue:restart` : demande aux workers de redémarrer après leur job courant.
 */
class Restart extends Command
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
    protected string $name = 'queue:restart';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Redémarre les workers de file d\'attente après l\'exécution de leur job en cours.';

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $cache = service('cache');
        $value = time();

        if (method_exists($cache, 'forever')) {
            $cache->forever(Worker::RESTART_CACHE_KEY, $value);
        } else {
            $cache->set(Worker::RESTART_CACHE_KEY, $value, 0);
        }

        $this->eol()->badge()->successFull('Signal de redémarrage envoyé aux workers de file d\'attente.');

        return EXIT_SUCCESS;
    }
}
