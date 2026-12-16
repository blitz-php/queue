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
 * Commande console `queue:forget` : supprime un job échoué spécifique par son identifiant.
 */
class Forget extends Command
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
    protected string $name = 'queue:forget';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Supprime un job échoué spécifique du stockage.';

    /**
     * {@inheritDoc}
     */
    protected array $arguments = [
        'id' => ['Identifiant (ID ou UUID) du job échoué à supprimer'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $id = trim((string) $this->argument('id', ''));

        if ($id === '') {
            $this->eol()->badge()->errorFull("Veuillez spécifier l'identifiant du job échoué à supprimer.");

            return EXIT_ERROR;
        }

        if (! service('queueFailer')->forget($id)) {
            $this->eol()->badge()->errorFull(sprintf("Aucun job échoué trouvé avec l'identifiant [%s].", $id));

            return EXIT_ERROR;
        }

        $this->eol()->badge()->successFull(sprintf('Le job échoué [%s] a été supprimé avec succès.', $id));

        return EXIT_SUCCESS;
    }
}
