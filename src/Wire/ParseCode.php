<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

enum ParseCode: string
{
    case UnassessedService = 'unassessed_service';
    case UnassessedGrant = 'unassessed_grant';
    case SkippedOrigin = 'skipped_origin';
    case UnknownGpcDate = 'unknown_gpc_date';
    case UnknownGpcSupport = 'unknown_gpc_support';
    case InvalidUtf8 = 'invalid_utf8';
    case UnexpectedBom = 'unexpected_bom';
    case InvalidJson = 'invalid_json';
    case DuplicateMember = 'duplicate_member';
    case InvalidText = 'invalid_text';
    case InvalidShape = 'invalid_shape';
    case MissingField = 'missing_field';
    case InvalidField = 'invalid_field';
    case DuplicateField = 'duplicate_field';
    case UnsupportedVersion = 'unsupported_version';
    case UnsupportedExtension = 'unsupported_extension';
    case UnsupportedRepresentation = 'unsupported_representation';
    case UnsupportedKeyType = 'unsupported_key_type';
    case PrivateKey = 'private_key';
    case SymmetricKey = 'symmetric_key';
    case DecoderWorkLimit = 'decoder_work_limit';
    case InputBytesLimit = 'input_bytes_limit';
    case DepthLimit = 'depth_limit';
    case ElementLimit = 'element_limit';
    case LineCountLimit = 'line_count_limit';
    /** Reserved for compatibility; no independent line-byte ceiling or emitter in Wire v1. */
    case LineBytesLimit = 'line_bytes_limit';
}
