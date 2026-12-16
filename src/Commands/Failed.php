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
 * Commande console `queue:failed` : liste les jobs définitivement en échec.
 */
class Failed extends Command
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
    protected string $name = 'queue:failed';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Affiche la liste de tous les jobs en échec.';

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--queue'      => ['Filtre les jobs échoués par nom de file'],
        '--connection' => ['Filtre les jobs échoués par nom de connexion'],
        '--json'       => ['Affiche la liste au format JSON'],
    ];

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        $queueFilter      = $this->option('queue');
        $connectionFilter = $this->option('connection');
        $asJson           = (bool) $this->option('json');

        $rows = [];

        foreach (service('queueFailer')->all() as $failed) {
            if ($queueFilter !== null && $queueFilter !== '' && ($failed->queue ?? null) !== $queueFilter) {
                continue;
            }

            if ($connectionFilter !== null && $connectionFilter !== '' && ($failed->connection ?? null) !== $connectionFilter) {
                continue;
            }

            $rows[] = [
                'ID'        => (string) ($failed->id ?? ''),
                'Connexion' => (string) ($failed->connection ?? ''),
                'File'      => (string) ($failed->queue ?? ''),
                'Job'       => $this->extractJobName((string) ($failed->payload ?? '')),
                'Échoué le' => (string) ($failed->failed_at ?? ''),
            ];
        }

        if ($asJson) {
            $jsonRows = array_map(static fn (array $row): array => [
                'id'         => $row['ID'],
                'connection' => $row['Connexion'],
                'queue'      => $row['File'],
                'job'        => $row['Job'],
                'failed_at'  => $row['Échoué le'],
            ], $rows);

            $this->writer->raw(
                json_encode($jsonRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
            );

            return EXIT_SUCCESS;
        }

        if ($rows === []) {
            $this->eol()->badge()->infoFull('Aucun job échoué trouvé.');

            return EXIT_SUCCESS;
        }

        $this->eol()->table($rows);

        return EXIT_SUCCESS;
    }

    /**
     * Extrait un nom de job lisible depuis le payload JSON.
     */
    protected function extractJobName(string $payload): string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return 'Inconnu';
        }

        if (is_string($decoded['displayName'] ?? null) && $decoded['displayName'] !== '') {
            return $decoded['displayName'];
        }

        if (is_string($decoded['data']['commandName'] ?? null) && $decoded['data']['commandName'] !== '') {
            return $decoded['data']['commandName'];
        }

        return is_string($decoded['job'] ?? null) && $decoded['job'] !== '' ? $decoded['job'] : 'Inconnu';
    }
}
