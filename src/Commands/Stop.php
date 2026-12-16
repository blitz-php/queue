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
 * Commande console `queue:stop` : envoie un signal d'arrêt gracieux aux workers en cours.
 */
class Stop extends Command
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
    protected string $name = 'queue:stop';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Demande aux workers de file d\'attente de s\'arrêter proprement après leur job courant.';

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--name' => ['Nom d\'un worker spécifique à arrêter (tous les workers par défaut)'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $cache = service('cache');
        $name  = trim((string) $this->option('name', ''));
        $key   = $name !== '' ? Worker::STOP_CACHE_KEY . '-' . $name : Worker::STOP_CACHE_KEY;
        $value = time();

        if (method_exists($cache, 'forever')) {
            $cache->forever($key, $value);
        } else {
            $cache->set($key, $value, 0);
        }

        $message = $name !== ''
            ? sprintf('Signal d\'arrêt gracieux envoyé au worker [%s].', $name)
            : 'Signal d\'arrêt gracieux envoyé à tous les workers de file d\'attente.';

        $this->eol()->badge()->successFull($message);

        return EXIT_SUCCESS;
    }
}
