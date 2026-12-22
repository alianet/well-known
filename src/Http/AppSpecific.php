<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;

final readonly class AppSpecific implements ServiceProvider
{
    public const string ID = 'appspecific';
    public const string REFERENCE = 'https://github.com/Vroo/well-known-uri-appspecific/blob/main/well-known-uri-for-application-specific-purposes.txt';
    public const string TEMPLATE = '/.well-known/appspecific/{name}';
    public const array METHODS = ['GET', 'HEAD'];
    private const array HEADERS = ['Cache-Control' => ['no-store']];

    private ServicePath $path;

    private function __construct(private string $name, private AppSpecificFile|AppSpecificStore|Origin $source)
    {
        $this->path = self::path($name);
    }

    public static function path(string $name): ServicePath
    {
        if (
            !str_contains($name, '.') || strtolower($name) !== $name || str_ends_with($name, '.')
            || filter_var($name, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME) === false
        ) {
            throw new InvalidArgumentException('Expected a lowercase reverse DNS application file name.');
        }

        return new ServicePath(self::ID, [$name]);
    }

    public static function publish(string $name, AppSpecificFile|AppSpecificStore $source): self
    {
        return new self($name, $source);
    }

    public static function redirect(string $name, string $origin, string $target): self
    {
        $destination = Origin::fromString($target);
        if ($destination->scheme !== 'https' || $destination->key() === Origin::fromString($origin)->key()) {
            throw new InvalidArgumentException('Expected a separate HTTPS destination for appspecific.');
        }

        return new self($name, $destination);
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict appspecific publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            $this->path,
            self::METHODS,
            $this->source instanceof Origin ? [302, 404] : [200, 404],
            ['Cache-Control', 'X-Content-Type-Options', $this->source instanceof Origin ? 'Location' : 'Content-Type'],
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        $origin = Origin::fromString($request->origin);
        if ($parameters !== [] || $request->path !== $this->path->template) {
            return new EndpointResult(404, self::HEADERS);
        }
        if ($this->source instanceof Origin) {
            if ($origin->key() === $this->source->key()) {
                return new EndpointResult(404, self::HEADERS);
            }

            return new EndpointResult(302, self::HEADERS + ['Location' => [$this->source->canonical() . $request->path]]);
        }

        $file = $this->source instanceof AppSpecificStore ? $this->source->lookup($origin, $this->name) : $this->source;
        if ($file === null) {
            return new EndpointResult(404, self::HEADERS);
        }

        return new EndpointResult(200, self::HEADERS + [
            'Content-Type' => [$file->mediaType],
            'X-Content-Type-Options' => ['nosniff'],
        ], $file->body);
    }
}
