<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use PHPUnit\Framework\TestCase;

final class WireTerraformTest extends TestCase
{
    public function testServiceMaps(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::Terraform, $profile);
            foreach ([['modules.v1' => '/v1'], ['modules.v2' => '/v2'], ['future.v9' => '/future'],
                ['modules.v1' => '/v1', 'modules.v2' => '/v2', 'future.v9' => '/future']] as $services) {
                $document = Standard::Terraform->provide(['services' => $services]);
                $body = Standard::Terraform->render($document, profile: $profile)->body;
                $origin = 'https://example.org';
                $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, profile: $profile)]]);
                $response = $resolver->resolve(new EndpointContext($origin, 'GET', Standard::Terraform->path()));
                self::assertNotNull($response);
                self::assertSame($body, $response->body);
                $result = $parser->parse($body, new ParseContext());
                self::assertSame(ParseOutcome::Parsed, $result->outcome);
                self::assertCount(\count($services), $result->value()?->children() ?? []);
                self::assertCount(\count($services) - (isset($services['modules.v1']) ? 1 : 0), $result->diagnostics);
                foreach ($services as $id => $url) {
                    self::assertSame($url, $result->value()?->member($id)?->scalar());
                }
                foreach ($result->diagnostics as $issue) {
                    self::assertSame(ParseCode::UnassessedService, $issue->code);
                    self::assertSame(Severity::Warning, $issue->severity);
                }
            }
        }
    }

    public function testLoginGrants(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::Terraform, $profile);
            foreach ([null, ['authz_code'], ['future'], ['authz_code', 'future'], []] as $grants) {
                foreach ([[], ['authz' => '/a'], ['token' => '/t'], ['authz' => '/a', 'token' => '/t']] as $endpoints) {
                    $login = ['client' => 'cli'] + $endpoints;
                    if ($grants !== null) {
                        $login['grant_types'] = $grants;
                    }
                    $required = $grants === null || \in_array('authz_code', $grants, true);
                    $valid = !$required || \count($endpoints) === 2;
                    $result = $parser->parse(json_encode(['login.v1' => $login], \JSON_THROW_ON_ERROR), new ParseContext());
                    self::assertSame($valid ? ParseOutcome::Parsed : ParseOutcome::Invalid, $result->outcome);
                    self::assertSame($valid, $result->value() !== null);
                    if (!$valid) {
                        continue;
                    }

                    self::assertCount($grants !== null && \in_array('future', $grants, true) ? 1 : 0, $result->diagnostics);
                    foreach ($result->diagnostics as $issue) {
                        self::assertSame(ParseCode::UnassessedGrant, $issue->code);
                        self::assertSame(Severity::Warning, $issue->severity);
                    }
                }
            }
        }
    }

    public function testInvalidStructureAndSecurity(): void
    {
        $invalid = ['{"bad":"/v"}', '{"modules.v0":"/v"}', '{"modules.v01":"/v"}',
            '{"modules.v2":{}}', '{"future.v9":42}', '{"login.v99":{}}'];
        foreach ([null, 'future', [1], ['']] as $grants) {
            $invalid[] = json_encode(['login.v1' => ['client' => 'cli', 'grant_types' => $grants]], \JSON_THROW_ON_ERROR);
        }
        foreach (['/a#fragment', '//user:secret@example.org', '/a?token=hidden', 'https://host:0', 'https://host:65536'] as $url) {
            $invalid[] = json_encode(['future.v9' => $url], \JSON_THROW_ON_ERROR);
            $invalid[] = json_encode(['login.v1' => ['client' => 'cli', 'grant_types' => ['future'], 'token' => $url]], \JSON_THROW_ON_ERROR);
        }
        foreach ([[0, 1], [1, 65536], [2, 1], [1], ['1', 2]] as $ports) {
            $invalid[] = json_encode(['login.v1' => ['client' => 'cli', 'grant_types' => ['future'], 'ports' => $ports]], \JSON_THROW_ON_ERROR);
        }
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($invalid as $body) {
                $result = (new JsonDocumentParser(Standard::Terraform, $profile))->parse($body, new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                self::assertNull($result->value());
                foreach ($result->diagnostics as $issue) {
                    self::assertStringNotContainsString('secret', $issue->message);
                    self::assertStringNotContainsString('hidden', $issue->message);
                }
            }
        }
    }

    public function testTransportAndPorts(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['localhost', 'web', '127.0.0.1', '[::1]'] as $host) {
                $body = json_encode(['modules.v2' => "http://$host:8080/v2"], \JSON_THROW_ON_ERROR);
                $result = (new JsonDocumentParser(Standard::Terraform, $profile))->parse($body, new ParseContext());
                self::assertSame($profile === ValidationProfile::Strict ? ParseOutcome::Invalid : ParseOutcome::Parsed, $result->outcome);
            }
            foreach ([[1, 65535], [1, 1], [65535, 65535]] as $ports) {
                $body = json_encode(['login.v1' => ['client' => 'cli', 'ports' => $ports, 'authz' => '/a', 'token' => '/t']], \JSON_THROW_ON_ERROR);
                self::assertSame(ParseOutcome::Parsed, (new JsonDocumentParser(Standard::Terraform, $profile))->parse($body, new ParseContext())->outcome);
            }
        }
    }
}
