<?php
/**
 * P7-222: ClientExec's side of a Zinn webhook delivery and of the reconcile cron, over the
 * ClientExec database (PDO). Every query comes from zinn-webhook-config.php, so a shop whose
 * schema differs changes a line of config, never this file. The module keeps its own
 * zinn_webhook table (last event applied per service), created on first use.
 *
 * @package Zinn\ClientExec
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

require_once __DIR__ . '/ZinnClientExecClient.php';

final class ZinnClientExecClientPdoStore implements ZinnClientExecClientWebhookStore
{
    /** @var array<string,string> panel status name => stored value */
    private array $values;

    /** @var array<string,true> service ids whose stored status is no configured value */
    private array $unknown = [];

    /**
     * @param array<string,mixed> $config The array zinn-webhook-config.php returns.
     */
    public function __construct(private \PDO $pdo, private array $config)
    {
        // An empty or null value (the constant was not defined, nothing typed) is NOT configured.
        $this->values = array_filter(
            array_map(static fn ($v): string => $v === null ? '' : (string) $v, (array) ($config['status_values'] ?? [])),
            static fn (string $v): bool => $v !== ''
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS zinn_webhook (service_id VARCHAR(64) PRIMARY KEY,'
            . ' last_occurred_at VARCHAR(64) NOT NULL, last_delivery VARCHAR(191) NOT NULL,'
            . ' updated_at DATETIME NULL)'
        );
    }

    /** @param array<string,mixed> $config */
    public static function fromConfig(array $config): self
    {
        $pdo = new \PDO(
            (string) $config['db_dsn'],
            (string) ($config['db_user'] ?? ''),
            (string) ($config['db_password'] ?? ''),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        return new self($pdo, $config);
    }

    public function secrets(): array
    {
        return array_values(array_filter(array_map('strval', (array) ($this->config['secrets'] ?? []))));
    }

    public function findService(string $siteId): ?array
    {
        $q = $this->pdo->prepare((string) $this->config['find_sql']);
        $q->execute(['site' => $siteId]);
        $row = $q->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $this->shape($row) : null;
    }

    /** @return list<array{id:string,status:string,site:string}> Every Zinn service, for the reconcile cron. */
    public function services(): array
    {
        $out = [];
        foreach ($this->pdo->query((string) $this->config['all_sql'], \PDO::FETCH_ASSOC) as $row) {
            $out[] = $this->shape($row);
        }
        return $out;
    }

    public function lastApplied(string $serviceId): ?string
    {
        $q = $this->pdo->prepare('SELECT last_occurred_at FROM zinn_webhook WHERE service_id = :id');
        $q->execute(['id' => $serviceId]);
        $value = $q->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    public function setStatus(string $serviceId, string $status, string $eventType): void
    {
        // VERIFY-FOR-YOUR-INSTALL refusal: ClientExec stores a status ALIAS id, and which ids your
        // install uses is not something this module can know. Never write a guessed value, and
        // never overwrite a status this config does not recognise (a custom alias).
        if (!isset($this->values[$status])) {
            throw new ZinnClientExecUnknownStatus('No stored value configured for ClientExec status "' . $status . '"; set status_values in zinn-webhook-config.php');
        }
        if (isset($this->unknown[$serviceId])) {
            throw new ZinnClientExecUnknownStatus('ClientExec service ' . $serviceId . ' has a status this config does not map; left unchanged (add it to status_values)');
        }
        $q = $this->pdo->prepare((string) $this->config['update_sql']);
        $q->execute(['status' => $this->values[$status], 'id' => $serviceId]);
    }

    public function remember(string $serviceId, string $occurredAt, string $delivery): void
    {
        $this->pdo->prepare('DELETE FROM zinn_webhook WHERE service_id = :id')->execute(['id' => $serviceId]);
        $this->pdo->prepare(
            'INSERT INTO zinn_webhook (service_id, last_occurred_at, last_delivery, updated_at)'
            . ' VALUES (:id, :at, :delivery, :now)'
        )->execute(['id' => $serviceId, 'at' => $occurredAt, 'delivery' => $delivery, 'now' => gmdate('Y-m-d H:i:s')]);
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:string,status:string,site:string}
     */
    private function shape(array $row): array
    {
        $stored = (string) ($row['status'] ?? '');
        $name = array_search($stored, $this->values, true);
        if ($name === false) {
            $this->unknown[(string) ($row['id'] ?? '')] = true;
        }
        return [
            'id' => (string) ($row['id'] ?? ''),
            'status' => $name === false ? $stored : (string) $name,
            'site' => (string) ($row['username'] ?? ''),
        ];
    }
}
