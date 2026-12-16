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
use BlitzPHP\Contracts\Cache\CacheInterface;
use BlitzPHP\Contracts\Event\EventManagerInterface;
use BlitzPHP\Contracts\Queue\Job;
use BlitzPHP\Queue\DTO\WorkerOptions;
use BlitzPHP\Queue\Events\QueueEvent;
use BlitzPHP\Queue\Events\QueueEventManager;
use BlitzPHP\Queue\Worker;
use BlitzPHP\Traits\Support\InteractsWithTime;
use BlitzPHP\Utilities\Date;
use BlitzPHP\Utilities\String\Stringable;
use Throwable;

/**
 * Commande console `queue:work` : traite les jobs en daemon ou un par un.
 */
class Work extends Command
{
    use InteractsWithTime;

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
    protected string $name = 'queue:work';

    /**
     * {@inheritDoc}
     */
    protected string $description = 'Traite les jobs de la file d\'attente en mode daemon.';

    /**
     * {@inheritDoc}
     */
    protected array $arguments = [
        'connection' => ['Nom de la connexion de file à traiter'],
    ];

    /**
     * {@inheritDoc}
     */
    protected array $options = [
        '--name'            => ['Nom du worker', 'default'],
        '--queue'           => ['Noms des files à traiter (séparés par des virgules)'],
        '--daemon'          => ['Exécute le worker en mode daemon (obsolète)'],
        '--once'            => ['Ne traite que le prochain job de la file'],
        '--stop-when-empty' => ['S\'arrête lorsque la file est vide'],
        '--delay'           => ['Secondes de délai avant retry d\'un job échoué (obsolète)', 0],
        '--backoff'         => ['Secondes d\'attente avant de relancer un job ayant levé une exception', 0],
        '--max-jobs'        => ['Nombre de jobs à traiter avant arrêt', 0],
        '--max-time'        => ['Durée maximale d\'exécution du worker (secondes)', 0],
        '--force'           => ['Force l\'exécution même en mode maintenance'],
        '--memory'          => ['Limite mémoire en mégaoctets', 128],
        '--sleep'           => ['Secondes d\'attente lorsqu\'aucun job n\'est disponible', 3],
        '--rest'            => ['Secondes de pause entre deux jobs', 0],
        '--timeout'         => ['Durée maximale d\'un processus enfant (secondes)', 60],
        '--tries'           => ['Nombre de tentatives avant d\'enregistrer l\'échec', 1],
        '--json'            => ['Affiche les informations du worker au format JSON'],
    ];

    /**
     * Instance du worker de file.
     */
    protected Worker $worker;

    /**
     * Implémentation du cache.
     */
    protected CacheInterface $cache;

    /**
     * Gestionnaire d'événements de l'application.
     */
    protected EventManagerInterface $events;

    /**
     * Horodatage de début du dernier job traité, s'il y en a un.
     */
    protected ?float $latestStartedAt = null;

    /**
     * Gestionnaire d'événements sur lequel les écouteurs du worker sont déjà enregistrés.
     */
    private static ?EventManagerInterface $registeredEvents = null;

    /**
     * Référence vers la commande active pour éviter la duplication des écouteurs.
     */
    private static ?self $activeCommand = null;

    /**
     * Indique si `stty` est disponible (null = pas encore sondé).
     */
    private static ?bool $stty = null;

    /**
     * {@inheritDoc}
     */
    public function handle()
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $this->worker = service('worker');
        $this->cache  = service('cache');
        $this->events = service('event');

        if ($this->downForMaintenance() && $this->option('once')) {
            $this->worker->sleep((int) $this->option('sleep', 3));

            return EXIT_SUCCESS;
        }

        // Écoute des événements de succès / échec pour afficher la progression en console.
        $this->listenForEvents();

        $connection = (string) ($this->argument('connection') ?: config('queue.default', 'database'));

        // File cible : option --queue, sinon valeur de configuration de la connexion.
        $queue = $this->getQueue($connection);

        if (! $this->outputUsingJson() && static::terminalHasSttyAvailable()) {
            $plural = count(explode(',', $queue)) > 1;
            $this->info(sprintf(
                $plural ? 'Traitement des jobs des files [%s]...' : 'Traitement des jobs de la file [%s]...',
                $queue,
            ))->eol();
        }

        return $this->runWorker(
            $connection,
            $queue,
        );
    }

    /**
     * Lance l'instance du worker.
     */
    protected function runWorker(string $connection, string $queue): int
    {
        $result = $this->worker
            ->setName((string) $this->option('name', 'default'))
            ->setCache($this->cache)
            ->{$this->option('once') ? 'runNextJob' : 'daemon'}(
                $connection,
                $queue,
                $this->gatherWorkerOptions(),
            );

        return is_int($result) ? $result : EXIT_SUCCESS;
    }

    /**
     * Regroupe les options du worker dans un seul objet.
     */
    protected function gatherWorkerOptions(): WorkerOptions
    {
        return new WorkerOptions(
            (string) $this->option('name', 'default'),
            max((int) $this->option('backoff', 0), (int) $this->option('delay', 0)),
            (int) $this->option('memory', 128),
            (int) $this->option('timeout', 60),
            (int) $this->option('sleep', 3),
            (int) $this->option('tries', 1),
            (bool) $this->option('force', false),
            (bool) $this->option('stop-when-empty', false),
            (int) $this->option('max-jobs', 0),
            (int) $this->option('max-time', 0),
            (int) $this->option('rest', 0),
        );
    }

    /**
     * Écoute les événements de file pour mettre à jour la sortie console.
     */
    protected function listenForEvents(): void
    {
        static::$activeCommand = $this;

        if (static::$registeredEvents === $this->events) {
            return;
        }

        $this->events->on(QueueEventManager::JOB_PROCESSING, static function (QueueEvent $event) {
            static::$activeCommand?->writeOutput($event->job, 'starting');
        });

        $this->events->on(QueueEventManager::JOB_PROCESSED, static function (QueueEvent $event) {
            static::$activeCommand?->writeOutput($event->job, 'success');
        });

        $this->events->on(QueueEventManager::JOB_RELEASED_AFTER_EXCEPTION, static function (QueueEvent $event) {
            static::$activeCommand?->writeOutput($event->job, 'released_after_exception');
        });

        $this->events->on(QueueEventManager::JOB_FAILED, static function (QueueEvent $event) {
            if (static::$activeCommand === null) {
                return;
            }

            static::$activeCommand->writeOutput($event->job, 'failed', $event->exception);
            static::$activeCommand->logFailedJob($event);
        });

        static::$registeredEvents = $this->events;
    }

    /**
     * Affiche l'état du worker (JSON ou TTY).
     */
    protected function writeOutput(Job $job, string $status, ?Throwable $exception = null): void
    {
        if ($this->isSilent()) {
            return;
        }

        $this->outputUsingJson()
            ? $this->writeOutputAsJson($job, $status, $exception)
            : $this->writeOutputForCli($job, $status);
    }

    /**
     * Affiche l'état du worker dans le terminal.
     */
    protected function writeOutputForCli(Job $job, string $status): void
    {
        $isVerbose = (bool) $this->option('verbose');

        $first = sprintf(
            '%s %s %s',
            $this->color->comment($this->now()->format('Y-m-d H:i:s')),
            $job->resolveName(),
            ! $isVerbose ? '' : sprintf(
                '%s %s',
                $this->color->comment((string) $job->getJobId()),
                $this->color->info($job->getConnectionName() . ' ' . $job->getQueue()),
            ),
        );

        if ($status === 'starting') {
            $this->latestStartedAt = microtime(true);

            $second = $this->color->warn('EN COURS', ['bold' => 1]);
        } else {
            $startedAt = $this->latestStartedAt ?? microtime(true);
            $runTime   = (float) number_format((microtime(true) - $startedAt) * 1000, 2, '.', '');
            $memory    = $isVerbose ? round(memory_get_usage(true) / 1024 / 1024, 1) . 'MB' : '';

            $second = $this->color->comment("{$runTime} ms" . ($memory ? " {$memory}" : '') . ' ');
            $second .= match ($status) {
                'success'                  => $this->color->ok('TERMINE', ['bold' => 1]),
                'released_after_exception' => $this->color->warn('RELANCE', ['bold' => 1]),
                default                    => $this->color->error('ECHEC', ['bold' => 1]),
            };
        }

        $this->justify($first, $second);
    }

    /**
     * Affiche l'état du worker au format JSON.
     */
    protected function writeOutputAsJson(Job $job, string $status, ?Throwable $exception = null): void
    {
        $log = array_filter([
            'level'      => $status === 'starting' || $status === 'success' ? 'info' : 'warning',
            'id'         => $job->getJobId(),
            'uuid'       => $job->uuid(),
            'connection' => $job->getConnectionName(),
            'queue'      => $job->getQueue(),
            'job'        => $job->resolveName(),
            'status'     => $status,
            'result'     => match (true) {
                $job->isDeleted()  => 'deleted',
                $job->isReleased() => 'released',
                $job->hasFailed()  => 'failed',
                default            => '',
            },
            'attempts'  => $job->attempts(),
            'exception' => $exception ? $exception::class : '',
            'message'   => $exception?->getMessage(),
            'timestamp' => $this->now()->format('Y-m-d\TH:i:s.uP'),
        ], static fn ($value) => $value !== '' && $value !== null);

        if ($status === 'starting') {
            $this->latestStartedAt = microtime(true);
        } else {
            $log['duration'] = round(microtime(true) - ($this->latestStartedAt ?? microtime(true)), 6);
        }

        $this->writer->raw(
            json_encode($log, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        );
    }

    /**
     * Retourne la date et l'heure courantes.
     */
    protected function now(): Date
    {
        $queueTimezone = config('queue.output_timezone');

        if ($queueTimezone && $queueTimezone !== config('app.timezone')) {
            return Date::now()->setTimezone($queueTimezone);
        }

        return Date::now();
    }

    /**
     * Enregistre un événement de job échoué.
     */
    protected function logFailedJob(QueueEvent $event): void
    {
        if (! config('queue.keep_failed_jobs', true)) {
            return;
        }

        service('queueFailer')->log(
            $event->connection,
            $event->job->getQueue(),
            $event->job->getRawBody(),
            $event->exception,
        );
    }

    /**
     * Retourne le nom de file à traiter par le worker.
     */
    protected function getQueue(string $connection): string
    {
        return (string) ($this->option('queue') ?: config(
            "queue.connections.{$connection}.queue",
            'default',
        ));
    }

    /**
     * Indique si l'application est en maintenance (et si le worker doit s'arrêter).
     */
    protected function downForMaintenance(): bool
    {
        if ((bool) $this->option('force')) {
            return false;
        }

        return function_exists('is_down_for_maintenance')
            ? is_down_for_maintenance()
            : (bool) config('app.maintenance.enable', false);
    }

    /**
     * Indique si la sortie du worker doit être en JSON.
     */
    protected function outputUsingJson(): bool
    {
        return filter_var($this->option('json'), FILTER_VALIDATE_BOOLEAN) === true;
    }

    /**
     * Réinitialise les variables statiques.
     */
    public static function flushState(): void
    {
        static::$activeCommand = null;
    }

    /**
     * Indique si la sortie console est silencieuse (non CLI ou mode suppress).
     */
    protected function isSilent(): bool
    {
        return $this->suppress || ! is_cli();
    }

    /**
     * Indique si le terminal courant prend en charge `stty`.
     *
     * @internal
     */
    protected static function terminalHasSttyAvailable(): bool
    {
        if (null !== self::$stty) {
            return self::$stty;
        }

        // Pas de vérification si shell_exec est désactivé
        if (! \function_exists('shell_exec')) {
            return false;
        }

        return self::$stty = (bool) @shell_exec('stty 2> ' . ('\\' === \DIRECTORY_SEPARATOR ? 'NUL' : '/dev/null'));
    }
}
