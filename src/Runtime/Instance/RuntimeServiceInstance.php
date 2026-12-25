<?php

declare(strict_types=1);

namespace App\Runtime\Instance;

use InvalidArgumentException;

final readonly class RuntimeServiceInstance
{
    public function __construct(
        public string $id,
        public string $runtimeTargetId,
        public string $runtimeTargetReference,
        public string $runtimeId,
        public string $adapter,
        public string $locator,
        public string $registeredAt,
    ) {
        foreach ([
            'id' => $id,
            'runtimeTargetId' => $runtimeTargetId,
            'runtimeTargetReference' => $runtimeTargetReference,
            'runtimeId' => $runtimeId,
            'adapter' => $adapter,
            'locator' => $locator,
        ] as $field => $value) {
            if (trim($value) === '' || strlen($value) > 255 || preg_match('/[\\x00-\\x1F\\x7F]/', $value) === 1) {
                throw new InvalidArgumentException(sprintf('Service Instance field %s is invalid.', $field));
            }
        }

        if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}\z/', $id) !== 1
            || preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}\z/', $runtimeTargetId) !== 1
            || preg_match('/\Aruntime-[a-f0-9]{32}\z/', $runtimeId) !== 1
            || preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}\z/', $adapter) !== 1) {
            throw new InvalidArgumentException('Service Instance identity is invalid.');
        }

        if (strtotime($registeredAt) === false) {
            throw new InvalidArgumentException('Service Instance registration timestamp is invalid.');
        }
    }

    /** @return array{id: string, runtime_target_id: string, runtime_target_reference: string, runtime_id: string, adapter: string, locator: string, registered_at: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'runtime_target_id' => $this->runtimeTargetId,
            'runtime_target_reference' => $this->runtimeTargetReference,
            'runtime_id' => $this->runtimeId,
            'adapter' => $this->adapter,
            'locator' => $this->locator,
            'registered_at' => $this->registeredAt,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        foreach (['id', 'runtime_target_id', 'runtime_target_reference', 'runtime_id', 'adapter', 'locator', 'registered_at'] as $key) {
            if (!is_string($data[$key] ?? null)) {
                throw new InvalidArgumentException(sprintf('Invalid Service Instance field: %s.', $key));
            }
        }

        return new self(
            $data['id'],
            $data['runtime_target_id'],
            $data['runtime_target_reference'],
            $data['runtime_id'],
            $data['adapter'],
            $data['locator'],
            $data['registered_at'],
        );
    }
}
