<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class AgentCard
{
    /** @return array<string, mixed> */
    public static function data(Fields $fields): array
    {
        $fields->only(
            'name',
            'description',
            'version',
            'supportedInterfaces',
            'defaultInputModes',
            'defaultOutputModes',
            'skills',
        );

        $interfaces = [];
        foreach ($fields->list('supportedInterfaces') as $index => $value) {
            $interface = $fields->record($value, "supportedInterfaces.$index");
            $interface->only('url', 'protocolBinding', 'protocolVersion');
            if (
                $interface->string('protocolVersion') !== '1.0'
                || $interface->string('protocolBinding') !== 'JSONRPC'
            ) {
                $interface->fail('', 'unsupported_binding', 'Expected the A2A 1.0 JSON-RPC binding.');
            }

            $interfaces[] = [
                'url' => Discovery::url($interface, 'url'),
                'protocolBinding' => 'JSONRPC',
                'protocolVersion' => '1.0',
            ];
        }

        $skills = [];
        $skillIds = [];
        foreach ($fields->list('skills') as $index => $value) {
            $skill = $fields->record($value, "skills.$index");
            $skill->only('id', 'name', 'description', 'tags');
            $id = $skill->string('id');
            if (isset($skillIds[$id])) {
                $skill->fail('id', 'duplicate_skill_id', 'Skill identifiers must be unique within the card.');
            }
            $skillIds[$id] = true;
            $skills[] = [
                'id' => $id,
                'name' => $skill->string('name'),
                'description' => $skill->string('description'),
                'tags' => $skill->strings('tags'),
            ];
        }

        return [
            'name' => $fields->string('name'),
            'description' => $fields->string('description'),
            'version' => $fields->string('version'),
            'supportedInterfaces' => $interfaces,
            'capabilities' => (object) [],
            'defaultInputModes' => self::mediaTypes($fields, 'defaultInputModes'),
            'defaultOutputModes' => self::mediaTypes($fields, 'defaultOutputModes'),
            'skills' => $skills,
        ];
    }

    /** @return non-empty-list<string> */
    private static function mediaTypes(Fields $fields, string $key): array
    {
        // RFC 6838 restricted names with RFC 9110 parameter syntax.
        $name = '[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]{0,126}';
        $token = '[!#$%&\x27*+.^_`|0-9A-Za-z~-]+';
        $quoted = '"(?:[^"\\\\]|\\\\.)*"';

        return $fields->strings($key, "@\\A$name/$name(?: *; *$token=(?:$token|$quoted))*\\z@D");
    }
}
