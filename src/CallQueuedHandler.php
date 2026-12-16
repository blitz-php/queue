<?php

/**
 * This file is part of BlitzPHP Queue.
 *
 * (c) 2026 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Queue;

use __PHP_Incomplete_Class;
use BlitzPHP\Contracts\Container\ContainerInterface;
use BlitzPHP\Contracts\Queue\Job;
use BlitzPHP\Contracts\Security\EncrypterInterface;
use BlitzPHP\Utilities\Helpers;
use BlitzPHP\Wolke\Exceptions\ModelNotFoundException;
use Exception;
use RuntimeException;
use Throwable;

/**
 * Handler invoqué par le worker pour désérialiser et exécuter un job utilisateur.
 */
class CallQueuedHandler
{
    /**
     * Constructeur
     */
    public function __construct(protected ContainerInterface $container)
    {
    }

    /**
     * Traite le job enfilé.
     * Méthode invoquée par le worker via JobName::parse().
     */
    public function call(Job $job, array $data): void
    {
        try {
            // Récupérer la commande (le job utilisateur)
            $command = $this->getCommand($data);

            // Vérifier si c'est une classe incomplète
            if ($command instanceof __PHP_Incomplete_Class) {
                throw new Exception('Job is incomplete class: ' . json_encode($command));
            }

            // Injecter les dépendances
            $command = $this->setJobInstanceIfNecessary($job, $command);

            // Si le job a déjà été supprimé, on arrête
            if ($job->isDeleted()) {
                return;
            }

            // Exécuter le job
            $this->executeCommand($command);

            // Si le job n'a pas été supprimé ou relâché, on le supprime
            if (! $job->isDeletedOrReleased()) {
                $job->delete();
            }
        } catch (ModelNotFoundException $e) {
            // Gérer le cas où un modèle n'est pas trouvé
            $this->handleModelNotFound($job, $e);
        }
    }

    /**
     * Récupère la commande (le job utilisateur) depuis les données
     */
    protected function getCommand(array $data): mixed
    {
        if (! isset($data['command'])) {
            throw new RuntimeException('Job data missing "command" key.');
        }

        // Si c'est déjà un objet (pour les jobs sync)
        if (is_object($data['command']) && ! is_string($data['command'])) {
            return $data['command'];
        }

        // Si c'est une chaîne sérialisée
        if (is_string($data['command'])) {
            // Vérifier si c'est du sérialisé PHP
            if (str_starts_with($data['command'], 'O:')) {
                $command = unserialize($data['command']);
                if ($command !== false) {
                    return $command;
                }
            }

            // Essayer de décrypter si c'est encrypté
            if ($this->container->bound(EncrypterInterface::class)) {
                try {
                    $decrypted = $this->container->get(EncrypterInterface::class)->decrypt($data['command']);
                    $command   = unserialize($decrypted);
                    if ($command !== false) {
                        return $command;
                    }
                } catch (Throwable $e) {
                    // Ignorer l'erreur de décryptage
                }
            }
        }

        throw new RuntimeException('Unable to extract job payload.');
    }

    /**
     * Attache l'instance de job au handler si le trait InteractsWithQueue est utilisé.
     */
    protected function setJobInstanceIfNecessary(Job $job, mixed $instance): mixed
    {
        // Vérifier si la classe utilise le trait InteractsWithQueue
        if (is_object($instance) && $this->usesInteractsWithQueue($instance)) {
            if (method_exists($instance, 'setJob')) {
                $instance->setJob($job);
            }
        }

        // Si c'est un CallQueuedClosure, on lui passe le container
        if ($instance instanceof CallQueuedClosure) {
            // Déjà géré dans executeCommand
        }

        return $instance;
    }

    /**
     * Vérifie si la classe utilise le trait InteractsWithQueue
     */
    protected function usesInteractsWithQueue(object $instance): bool
    {
        $traits = Helpers::classUsesRecursive($instance);

        return isset($traits[Traits\InteractsWithQueue::class])
               || isset($traits['BlitzPHP\\Queue\\Traits\\InteractsWithQueue']);
    }

    /**
     * Exécute la commande (le job)
     */
    protected function executeCommand(object $command): void
    {
        // Si c'est un CallQueuedClosure
        if ($command instanceof CallQueuedClosure) {
            $command->handle($this->container);

            return;
        }

        // Si le job a une méthode handle() (cas standard)
        if (method_exists($command, 'handle')) {
            $this->container->call([$command, 'handle']);

            return;
        }

        // Si c'est callable (__invoke)
        if (is_callable($command)) {
            $this->container->call($command);

            return;
        }

        throw new RuntimeException(
            'Job does not have a handle() method and is not callable: ' . $command::class,
        );
    }

    /**
     * Récupère le nom du job pour les logs
     */
    protected function getJobName(?object $command, array $data): string
    {
        if ($command !== null) {
            return $command::class;
        }

        return $data['commandName'] ?? $data['displayName'] ?? 'Unknown';
    }

    /**
     * Gère le cas où un modèle n'est pas trouvé
     */
    protected function handleModelNotFound(Job $job, ModelNotFoundException $e): void
    {
        $payload = $job->payload();

        // Vérifier si on doit supprimer le job quand les modèles sont manquants
        if (isset($payload['deleteWhenMissingModels']) && $payload['deleteWhenMissingModels']) {
            $job->delete();
            logger()->warning('Job deleted because model was not found', [
                'job_id' => $job->getJobId(),
                'queue'  => $job->getQueue(),
                'model'  => $e->getModel(),
            ]);

            return;
        }

        // Sinon, on marque comme échoué
        $job->fail($e);
    }

    /**
     * Méthode appelée quand le job échoue définitivement
     * (appelée par le worker après max attempts)
     */
    public function failed(array $data, Throwable $e, string $uuid, ?Job $job = null): void
    {
        try {
            $command = $this->getCommand($data);

            if ($command instanceof __PHP_Incomplete_Class) {
                return;
            }

            if ($job !== null) {
                $command = $this->setJobInstanceIfNecessary($job, $command);
            }

            // Appeler la méthode failed du job si elle existe
            if (is_object($command) && method_exists($command, 'failed')) {
                $command->failed($e);
            }

            logger()->critical('Job permanently failed', [
                'job'   => $this->getJobName($command ?? null, $data),
                'uuid'  => $uuid,
                'error' => $e->getMessage(),
            ]);
        } catch (Throwable $handledError) {
            // Ignorer les erreurs dans failed()
            logger()->error('Error in CallQueuedHandler::failed', [
                'error' => $handledError->getMessage(),
            ]);
        }
    }
}
