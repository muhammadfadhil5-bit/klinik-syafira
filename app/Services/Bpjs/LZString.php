<?php

namespace App\Services\Bpjs;

/**
 * Port minimal LZ-String (pieroxy/lz-string 1.4.x) untuk format "EncodedURIComponent",
 * dipakai BPJS untuk mengompres respons yang telah didekripsi.
 * String diproses sebagai unit kode UTF-16 (sama seperti JavaScript).
 */
final class LZString
{
    private const KEY = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+-$';

    public static function decompressFromEncodedURIComponent(?string $input): ?string
    {
        if ($input === null) return '';
        if ($input === '') return null;
        $input = str_replace(' ', '+', $input);
        $map = array_flip(str_split(self::KEY));
        $len = strlen($input);

        return self::decompress($len, 32, fn (int $i) => $i < $len ? ($map[$input[$i]] ?? 0) : 0);
    }

    public static function compressToEncodedURIComponent(?string $input): string
    {
        if ($input === null || $input === '') return '';
        return self::compress(self::units($input), 6, fn (int $v) => self::KEY[$v]);
    }

    /** UTF-8 → daftar unit UTF-16 (masing-masing string 2 byte big-endian). */
    private static function units(string $s): array
    {
        return str_split(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8'), 2);
    }

    private static function code(string $unit): int
    {
        return (ord($unit[0]) << 8) | ord($unit[1]);
    }

    private static function chr16(int $code): string
    {
        return chr(($code >> 8) & 0xFF).chr($code & 0xFF);
    }

    private static function decompress(int $length, int $resetValue, callable $next): ?string
    {
        $dictionary = [0 => 0, 1 => 1, 2 => 2];
        $enlargeIn = 4;
        $dictSize = 4;
        $numBits = 3;
        $result = [];
        $val = $next(0);
        $position = $resetValue;
        $index = 1;

        $read = function (int $bitCount) use (&$val, &$position, &$index, $resetValue, $next): int {
            $bits = 0;
            $power = 1;
            $max = 1 << $bitCount;
            while ($power !== $max) {
                $resb = $val & $position;
                $position >>= 1;
                if ($position === 0) {
                    $position = $resetValue;
                    $val = $next($index++);
                }
                $bits |= ($resb > 0 ? 1 : 0) * $power;
                $power <<= 1;
            }
            return $bits;
        };

        $c = match ($read(2)) {
            0 => self::chr16($read(8)),
            1 => self::chr16($read(16)),
            default => null,
        };
        if ($c === null) return '';

        $dictionary[3] = $c;
        $w = $c;
        $result[] = $c;

        while (true) {
            if ($index > $length) return '';
            $cc = $read($numBits);
            switch ($cc) {
                case 0:
                case 1:
                    $dictionary[$dictSize++] = self::chr16($read($cc === 0 ? 8 : 16));
                    $cc = $dictSize - 1;
                    $enlargeIn--;
                    break;
                case 2:
                    return mb_convert_encoding(implode('', $result), 'UTF-8', 'UTF-16BE');
            }
            if ($enlargeIn === 0) {
                $enlargeIn = 1 << $numBits;
                $numBits++;
            }
            if (isset($dictionary[$cc]) && is_string($dictionary[$cc])) {
                $entry = $dictionary[$cc];
            } elseif ($cc === $dictSize) {
                $entry = $w.substr($w, 0, 2);
            } else {
                return null;
            }
            $result[] = $entry;
            $dictionary[$dictSize++] = $w.substr($entry, 0, 2);
            $enlargeIn--;
            $w = $entry;
            if ($enlargeIn === 0) {
                $enlargeIn = 1 << $numBits;
                $numBits++;
            }
        }
    }

    private static function compress(array $units, int $bitsPerChar, callable $toChar): string
    {
        $dict = [];
        $toCreate = [];
        $w = '';
        $enlargeIn = 2;
        $dictSize = 3;
        $numBits = 2;
        $out = '';
        $dataVal = 0;
        $dataPos = 0;

        $write = function (int $value, int $bits, bool $lsbFirst = true) use (&$dataVal, &$dataPos, &$out, $bitsPerChar, $toChar) {
            for ($i = 0; $i < $bits; $i++) {
                $dataVal = ($dataVal << 1) | ($value & 1);
                if ($dataPos === $bitsPerChar - 1) {
                    $dataPos = 0;
                    $out .= $toChar($dataVal);
                    $dataVal = 0;
                } else {
                    $dataPos++;
                }
                $value >>= 1;
            }
        };

        $emit = function (string $w) use (&$toCreate, &$dict, &$enlargeIn, &$numBits, $write) {
            if (isset($toCreate['_'.$w])) {
                $code = self::code(substr($w, 0, 2));
                if ($code < 256) {
                    $write(0, $numBits);
                    $write($code, 8);
                } else {
                    $write(1, $numBits);
                    $write($code, 16);
                }
                $enlargeIn--;
                if ($enlargeIn === 0) {
                    $enlargeIn = 1 << $numBits;
                    $numBits++;
                }
                unset($toCreate['_'.$w]);
            } else {
                $write($dict['_'.$w], $numBits);
            }
            $enlargeIn--;
            if ($enlargeIn === 0) {
                $enlargeIn = 1 << $numBits;
                $numBits++;
            }
        };

        foreach ($units as $c) {
            if (! isset($dict['_'.$c])) {
                $dict['_'.$c] = $dictSize++;
                $toCreate['_'.$c] = true;
            }
            $wc = $w.$c;
            if (isset($dict['_'.$wc])) {
                $w = $wc;
            } else {
                $emit($w);
                $dict['_'.$wc] = $dictSize++;
                $w = $c;
            }
        }
        if ($w !== '') $emit($w);

        $write(2, $numBits);
        while (true) {
            $dataVal <<= 1;
            if ($dataPos === $bitsPerChar - 1) {
                $out .= $toChar($dataVal);
                break;
            }
            $dataPos++;
        }
        return $out;
    }
}
