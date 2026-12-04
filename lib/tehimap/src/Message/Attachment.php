<?php

declare(strict_types=1);

namespace Tehimap\Imap\Message;

/**
 * A single decoded attachment: the fixed metadata identifying and describing it, plus its actual
 * bytes once the raw fetched body section has been decoded out of its transfer encoding.
 */
final class Attachment
{
    public function __construct(
        public readonly string $partNumber,
        public readonly ?string $filename,
        public readonly string $mimeType,
        public readonly int $size,
        public readonly string $encoding,
        public readonly string $content,
    ) {
    }

    /**
     * Decodes a raw BODY[...] section back into its original bytes, based on the Content-Transfer-
     * Encoding it was sent with. BASE64 is unwrapped of whitespace/line breaks before decoding
     * (servers wrap it across multiple lines); QUOTED-PRINTABLE is run through PHP's built-in
     * decoder; anything else (7BIT, 8BIT, BINARY, empty, or unrecognized) is already the actual
     * bytes and is returned unchanged.
     */
    public static function decode(string $rawContent, string $encoding): string
    {
        if (strcasecmp($encoding, 'BASE64') === 0) {
            $stripped = preg_replace('/\s+/', '', $rawContent) ?? '';

            return base64_decode($stripped, true) ?: '';
        }

        if (strcasecmp($encoding, 'QUOTED-PRINTABLE') === 0) {
            return quoted_printable_decode($rawContent);
        }

        return $rawContent;
    }
}
