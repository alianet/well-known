<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class ServiceDefinition
{
    private const array EXTERNAL_ONLY = [
        CoapEap::ID => CoapEap::NOTICE,
        Dots::ID => Dots::NOTICE,
        Masque::ID => Masque::NOTICE,
        Mercure::ID => Mercure::NOTICE,
        Edhoc::ID => Edhoc::NOTICE,
        Rd::ID => Rd::NOTICE,
        Thread::ID => Thread::NOTICE,
    ];

    /**
     * @param list<string> $methods
     * @param list<int> $statuses
     * @param list<string> $responseHeaders
     */
    public function __construct(
        public ServicePath $path,
        public array $methods,
        public array $statuses,
        public array $responseHeaders,
        public int $maxBodyBytes = 0,
        public bool $requiresHttps = true,
    ) {
        if (isset(self::EXTERNAL_ONLY[$path->suffix])) {
            throw new InvalidArgumentException(self::EXTERNAL_ONLY[$path->suffix]);
        }
        if ($maxBodyBytes < 0 || $maxBodyBytes === \PHP_INT_MAX || $methods === [] || $statuses === []) {
            throw new InvalidArgumentException('Invalid service limits or empty policy.');
        }
        foreach ($methods as $method) {
            if (preg_match('/\A[A-Z][A-Z0-9-]*\z/', $method) !== 1) {
                throw new InvalidArgumentException('Invalid service method.');
            }
        }
        foreach ($statuses as $status) {
            if ($status < 200 || $status > 599) {
                throw new InvalidArgumentException('Invalid service response status.');
            }
        }
        self::validateHeaders($responseHeaders);
    }

    public function accepts(EndpointResult $result): bool
    {
        if (!\in_array($result->statusCode, $this->statuses, true)) {
            return false;
        }
        $allowed = array_flip(array_map('strtolower', $this->responseHeaders));
        foreach ($result->headers as $name => $values) {
            $key = strtolower($name);
            if (!isset($allowed[$key]) || !self::validValues($values)) {
                return false;
            }
            unset($allowed[$key]);
        }

        return true;
    }

    /** @param list<string> $responseHeaders */
    private static function validateHeaders(array $responseHeaders): void
    {
        foreach ($responseHeaders as $name) {
            if (
                preg_match('/\A[A-Za-z][A-Za-z0-9-]*\z/', $name) !== 1
                || \in_array(strtolower($name), ['connection', 'content-length', 'transfer-encoding', 'upgrade', 'trailer', 'te'], true)
            ) {
                throw new InvalidArgumentException('Invalid service response header.');
            }
        }
    }

    private static function validValues(mixed $values): bool
    {
        if (!\is_array($values) || !array_is_list($values) || $values === []) {
            return false;
        }
        foreach ($values as $value) {
            if (!\is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value) !== 0) {
                return false;
            }
        }

        return true;
    }
}
