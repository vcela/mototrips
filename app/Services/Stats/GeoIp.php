<?php

declare(strict_types=1);

namespace App\Services\Stats;

/**
 * Minimal reader for MaxMind DB (.mmdb) files – enough to look up the country
 * of an IP address in the DB-IP Lite country database. The IP itself is never stored.
 * Format specification: https://maxmind.github.io/MaxMind-DB/
 */
final class GeoIp
{
    private const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";
    private const DATA_SECTION_SEPARATOR = 16;

    private string $db;
    private int $nodeCount;
    private int $recordSize;
    private int $ipVersion;
    private int $searchTreeSize;
    private int $dataStart;

    private static ?self $instance = null;

    public static function country(string $ip, string $file): ?string
    {
        if (!is_file($file)) {
            return null;
        }
        try {
            self::$instance ??= new self($file);
            $record = self::$instance->lookup($ip);
            $code = $record['country']['iso_code'] ?? null;
            return is_string($code) ? $code : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function __construct(string $file)
    {
        $this->db = (string) file_get_contents($file);
        $pos = strrpos($this->db, self::METADATA_MARKER);
        if ($pos === false) {
            throw new \RuntimeException('Invalid MMDB file');
        }
        [$meta] = $this->decode($pos + strlen(self::METADATA_MARKER), 0);
        $this->nodeCount = (int) $meta['node_count'];
        $this->recordSize = (int) $meta['record_size'];
        $this->ipVersion = (int) $meta['ip_version'];
        $this->searchTreeSize = (int) ($this->nodeCount * $this->recordSize / 4);
        $this->dataStart = $this->searchTreeSize + self::DATA_SECTION_SEPARATOR;
    }

    private function lookup(string $ip): ?array
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return null;
        }
        $bits = strlen($packed) * 8;
        $node = 0;
        // IPv4 addresses in an IPv6 tree start after 96 zero bits.
        if ($this->ipVersion === 6 && $bits === 32) {
            for ($i = 0; $i < 96 && $node < $this->nodeCount; $i++) {
                $node = $this->readNode($node, 0);
            }
        }
        for ($i = 0; $i < $bits && $node < $this->nodeCount; $i++) {
            $bit = (ord($packed[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $node = $this->readNode($node, $bit);
        }
        if ($node <= $this->nodeCount) {
            return null;
        }
        $offset = $node - $this->nodeCount - self::DATA_SECTION_SEPARATOR;
        [$record] = $this->decode($this->dataStart + $offset, $this->dataStart);
        return is_array($record) ? $record : null;
    }

    private function readNode(int $node, int $index): int
    {
        $base = $node * $this->recordSize / 4;
        switch ($this->recordSize) {
            case 24:
                $b = substr($this->db, (int) ($base + $index * 3), 3);
                return unpack('N', "\0" . $b)[1];
            case 28:
                $b = substr($this->db, (int) $base, 7);
                if ($index === 0) {
                    return ((ord($b[3]) & 0xF0) << 20) | unpack('N', "\0" . substr($b, 0, 3))[1];
                }
                return ((ord($b[3]) & 0x0F) << 24) | unpack('N', "\0" . substr($b, 4, 3))[1];
            case 32:
                return unpack('N', substr($this->db, (int) ($base + $index * 4), 4))[1];
        }
        throw new \RuntimeException('Unsupported record size');
    }

    /** @return array{0: mixed, 1: int} decoded value and next offset */
    private function decode(int $offset, int $base): array
    {
        $ctrl = ord($this->db[$offset++]);
        $type = $ctrl >> 5;
        if ($type === 1) { // pointer
            $size = ($ctrl >> 3) & 0x3;
            $vvv = $ctrl & 0x7;
            $bytes = substr($this->db, $offset, $size + 1);
            $offset += $size + 1;
            $pointer = match ($size) {
                0 => ($vvv << 8) | ord($bytes[0]),
                1 => (($vvv << 16) | unpack('n', $bytes)[1]) + 2048,
                2 => (($vvv << 24) | unpack('N', "\0" . $bytes)[1]) + 526336,
                default => unpack('N', $bytes)[1],
            };
            [$value] = $this->decode($base + $pointer, $base);
            return [$value, $offset];
        }
        if ($type === 0) { // extended
            $type = 7 + ord($this->db[$offset++]);
        }
        $size = $ctrl & 0x1F;
        if ($size >= 29) {
            $extra = $size - 28;
            $n = unpack('N', str_pad(substr($this->db, $offset, $extra), 4, "\0", STR_PAD_LEFT))[1];
            $offset += $extra;
            $size = match ($extra) { 1 => 29 + $n, 2 => 285 + $n, default => 65821 + $n };
        }

        switch ($type) {
            case 2: // utf8 string
                return [substr($this->db, $offset, $size), $offset + $size];
            case 3: // double
                return [unpack('E', substr($this->db, $offset, 8))[1], $offset + 8];
            case 4: // bytes
                return [substr($this->db, $offset, $size), $offset + $size];
            case 5: case 6: case 9: case 10: // uint16, uint32, uint64, uint128
                $value = 0;
                for ($i = 0; $i < $size; $i++) {
                    $value = ($value << 8) | ord($this->db[$offset + $i]);
                }
                return [$value, $offset + $size];
            case 7: // map
                $map = [];
                for ($i = 0; $i < $size; $i++) {
                    [$key, $offset] = $this->decode($offset, $base);
                    [$map[$key], $offset] = $this->decode($offset, $base);
                }
                return [$map, $offset];
            case 8: // int32
                $v = unpack('N', str_pad(substr($this->db, $offset, $size), 4, "\0", STR_PAD_LEFT))[1];
                return [$v >= 0x80000000 ? $v - 0x100000000 : $v, $offset + $size];
            case 11: // array
                $list = [];
                for ($i = 0; $i < $size; $i++) {
                    [$list[], $offset] = $this->decode($offset, $base);
                }
                return [$list, $offset];
            case 14: // boolean
                return [$size !== 0, $offset];
            case 15: // float
                return [unpack('G', substr($this->db, $offset, 4))[1], $offset + 4];
        }
        throw new \RuntimeException('Unknown MMDB type ' . $type);
    }
}
