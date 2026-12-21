<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Behat\Gherkin\Node\TableNode;
use JsonException;

use function Safe\json_decode;

/**
 * The data of a request a feature's table describes: every cell is text, except `sticky`,
 * `silent` and `actions`, which are JSON (`true`, `[{"title": "Done", "link": "/a"}]`) so a
 * scenario can give them the right type or a wrong one (a cell that is not JSON stays text).
 */
final class RequestData
{
    private const array JSON_FIELDS = ['sticky', 'silent', 'actions'];

    /** @return array<array-key, mixed> */
    public static function from(TableNode $table): array
    {
        $data = [];
        foreach ($table->getRowsHash() as $field => $cell) {
            $data[$field] = in_array($field, self::JSON_FIELDS, true) && is_string($cell) ? self::json($cell) : $cell;
        }

        return $data;
    }

    private static function json(string $cell): mixed
    {
        try {
            return json_decode($cell, true);
        } catch (JsonException) {
            return $cell;
        }
    }
}
