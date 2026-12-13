<?php

declare(strict_types=1);

namespace Internal\Toml\Encoder;

use Internal\Toml\Node\Document;
use Internal\Toml\Node\Entry;
use Internal\Toml\Node\Key;
use Internal\Toml\Node\Position;
use Internal\Toml\Node\Table;
use Internal\Toml\Node\TableArray;

/**
 * Converts PHP array to TOML Document AST.
 *
 * @internal
 */
final class ArrayToDocumentConverter
{
    /**
     * @param array<string, mixed> $data
     */
    public function convert(array $data): Document
    {
        $nodes = [];
        $position = new Position(1, 1, 0);

        // Flatten the data structure to handle nested tables.
        // Paths are kept as lists of key segments, so a key that contains a dot
        // (such as "lobby.example.com") stays one key and is written quoted.
        $flatData = $this->flattenData($data);

        // Categorize flattened data into root entries, tables, and table arrays
        [$rootEntries, $tables, $tableArrays] = $this->categorizeData($flatData);

        // Root key-value pairs first
        foreach ($rootEntries as [$path, $value]) {
            $nodes[] = $this->createEntry($path, $value);
        }

        // Regular tables
        foreach ($tables as [$path, $tableData]) {
            $nodes[] = $this->createTable($path, $tableData);
        }

        // Table arrays
        foreach ($tableArrays as [$path, $arrayItems]) {
            foreach ($arrayItems as $item) {
                $nodes[] = $this->createTableArray($path, $item);
            }
        }

        return new Document($nodes, $position);
    }

    /**
     * Flattens nested array structure into key paths.
     *
     * Example:
     * ['github' => ['token' => ['key' => 'val']]]
     * becomes:
     * [[['github', 'token'], ['key' => 'val']]]
     *
     * @param array<string, mixed> $data
     * @param list<string> $prefix
     * @return list<array{0: list<string>, 1: mixed}>
     */
    private function flattenData(array $data, array $prefix = []): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (!\is_string($key)) {
                throw new \InvalidArgumentException('TOML keys must be strings, got: ' . \get_debug_type($key));
            }

            $path = [...$prefix, $key];

            if (\is_array($value) && !$this->isTableArray($value) && $this->isAssociativeArray($value)) {
                // Check if this table has only scalar/array values (leaf table)
                // or if it has nested tables
                $hasNestedTables = false;
                foreach ($value as $subValue) {
                    if (\is_array($subValue) && $this->isAssociativeArray($subValue) && !$this->isTableArray($subValue)) {
                        $hasNestedTables = true;
                        break;
                    }
                }

                if ($hasNestedTables) {
                    // Recursively flatten nested tables
                    foreach ($this->flattenData($value, $path) as $flat) {
                        $result[] = $flat;
                    }
                    continue;
                }
            }

            // Scalar, list, table array or leaf table - keep as is
            $result[] = [$path, $value];
        }

        return $result;
    }

    /**
     * Categorizes data into root entries, tables, and table arrays.
     *
     * @param list<array{0: list<string>, 1: mixed}> $data
     * @return array{0: list<array{0: list<string>, 1: mixed}>, 1: list<array{0: list<string>, 1: array}>, 2: list<array{0: list<string>, 1: list<array>}>}
     */
    private function categorizeData(array $data): array
    {
        $rootEntries = [];
        $tables = [];
        $tableArrays = [];

        foreach ($data as [$path, $value]) {
            if (!\is_array($value)) {
                // Scalar value → root entry
                $rootEntries[] = [$path, $value];
            } elseif ($this->isTableArray($value)) {
                // List of associative arrays → table array
                $tableArrays[] = [$path, $value];
            } elseif ($this->isAssociativeArray($value)) {
                // Associative array → table
                $tables[] = [$path, $value];
            } else {
                // Simple array → root entry with array value
                $rootEntries[] = [$path, $value];
            }
        }

        return [$rootEntries, $tables, $tableArrays];
    }

    /**
     * @param list<string> $path
     */
    private function createEntry(array $path, mixed $value): Entry
    {
        $keyNode = $this->createKey($path);
        $valueNode = ValueFactory::create($value);
        $position = new Position(0, 0, 0);

        return new Entry($keyNode, $valueNode, null, $position);
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $data
     */
    private function createTable(array $path, array $data): Table
    {
        $keyNode = $this->createKey($path);
        $entries = [];
        $position = new Position(0, 0, 0);

        // Add all entries (data is already flattened, so no nested tables here)
        foreach ($data as $key => $value) {
            if (!\is_string($key)) {
                throw new \InvalidArgumentException('TOML keys must be strings, got: ' . \get_debug_type($key));
            }
            $entries[] = $this->createEntry([$key], $value);
        }

        return new Table($keyNode, $entries, null, $position);
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $data
     */
    private function createTableArray(array $path, array $data): TableArray
    {
        $keyNode = $this->createKey($path);
        $entries = [];
        $position = new Position(0, 0, 0);

        foreach ($data as $key => $value) {
            if (!\is_string($key)) {
                throw new \InvalidArgumentException('TOML keys must be strings, got: ' . \get_debug_type($key));
            }

            $entries[] = $this->createEntry([$key], $value);
        }

        return new TableArray($keyNode, $entries, null, $position);
    }

    /**
     * @param list<string> $path Key segments, each one written quoted if it needs to be.
     */
    private function createKey(array $path): Key
    {
        return new Key($path, new Position(0, 0, 0));
    }

    /**
     * Determines if an array is associative (not a list).
     */
    private function isAssociativeArray(array $arr): bool
    {
        return $arr !== [] and !\array_is_list($arr);
    }

    /**
     * Determines if an array is a table array.
     * Table array: list of associative arrays.
     *
     * Example: [['name' => 'A'], ['name' => 'B']]
     */
    private function isTableArray(array $arr): bool
    {
        if (!\array_is_list($arr) or $arr === []) {
            return false;
        }

        // Check if all elements are associative arrays
        foreach ($arr as $item) {
            if (!\is_array($item) or !$this->isAssociativeArray($item)) {
                return false;
            }
        }

        return true;
    }
}
