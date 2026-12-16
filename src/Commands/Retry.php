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
use BlitzPHP\Utilities\Date;

/**
 * Commande console `queue:retry` : remet un ou plusieurs jobs échoués en file d'attente.
 */
class Retry extends Command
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
    protected string $name = 'queue:retry';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Relance un ou plusieurs jobs échoués.';

    /**
     * {@inheritDoc}
     */
    protected array $arguments = [
        'id' => ['Identifiant(s) du job échoué (ID, UUID, séparés par des virgules ou "all")'],
    ];

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--queue' => ['Relance tous les jobs échoués d\'une file spécifique'],
        '--range' => ['Plage d\'identifiants numériques à relancer (ex. 1-5)'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $ids = $this->resolveJobIds();

        if ($ids === null) {
            return EXIT_ERROR;
        }

        if ($ids === []) {
            $this->eol()->badge()->infoFull('Aucun job échoué à relancer.');

            return EXIT_SUCCESS;
        }

        $failer  = service('queueFailer');
        $queue   = service('queue');
        $retried = 0;
        $missing = 0;

        foreach ($ids as $id) {
            $job = $failer->find($id);

            if ($job === null) {
                $missing++;
                $this->warn(sprintf("Impossible de trouver le job échoué [%s].", $id))->eol();
                continue;
            }

            $payload = $this->resetPayload((string) $job->payload);

            $queue->driver($job->connection)->pushRaw($payload, $job->queue);
            $failer->forget($id);

            $retried++;
            $this->ok(sprintf("Le job échoué [%s] a été remis dans la file [%s].", $id, $job->queue))->eol();
        }

        if ($retried === 0 && $missing > 0) {
            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }

    /**
     * Détermine la liste des identifiants à relancer (`--queue`, `--range`, `all` ou CSV).
     *
     * @return list<int|string>|null `null` si les paramètres fournis sont invalides.
     */
    protected function resolveJobIds(): ?array
    {
        $failer = service('queueFailer');

        if (($queueOption = $this->option('queue')) !== null && $queueOption !== '') {
            return array_values($failer->ids((string) $queueOption));
        }

        if (($range = $this->option('range')) !== null && $range !== '') {
            if (! preg_match('/^(\d+)-(\d+)$/', trim((string) $range), $matches) || (int) $matches[1] > (int) $matches[2]) {
                $this->eol()->badge()->errorFull("Format de plage invalide pour --range (attendu : debut-fin, ex. 1-5).");

                return null;
            }

            return array_map('strval', range((int) $matches[1], (int) $matches[2]));
        }

        $idArg = trim((string) $this->argument('id', ''));

        if ($idArg === '') {
            $this->eol()->badge()->errorFull('Veuillez spécifier un identifiant de job, "all", --queue ou --range.');

            return null;
        }

        if (strtolower($idArg) === 'all') {
            return array_values($failer->ids());
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $idArg)),
            static fn (string $id): bool => $id !== '',
        ));
    }

    /**
     * Réinitialise le payload du job (tentatives et fenêtre `retryUntil`) avant réinsertion.
     */
    protected function resetPayload(string $payload): string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return $payload;
        }

        $decoded['attempts'] = 0;

        if (isset($decoded['pushedAt'], $decoded['retryUntil']) && is_numeric($decoded['pushedAt']) && is_numeric($decoded['retryUntil'])) {
            $ttl                   = max(0, (int) $decoded['retryUntil'] - (int) $decoded['pushedAt']);
            $now                   = Date::now()->getTimestamp();
            $decoded['pushedAt']   = $now;
            $decoded['retryUntil'] = $now + $ttl;
        }

        $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE);

        return $encoded !== false ? $encoded : $payload;
    }
}
