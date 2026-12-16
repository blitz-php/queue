<?php

/**
 * This file is part of BlitzPHP Queue.
 *
 * (c) 2026 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Queue\Config;

/**
 * Enregistrement des fichiers de configuration publiables du composant Queue.
 */
class Registrar
{
    /**
     * Retourne les noms des fichiers de configuration publiables.
     *
     * @return list<string>
     */
    public static function config(): array
    {
        return ['queue'];
    }
}
