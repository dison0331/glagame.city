<?php
/**
 * 极简 TOML 读写（仅覆盖本项目设置文件所需语法）
 * 支持：注释、[section] 表头、字符串（基本/字面量）、整数、浮点、布尔、一维数组。
 * 说明：PHP 7.4 无内置 TOML 解析，故实现最小可用子集；设置文件由本模块统一生成，格式可控。
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_toml_strip_comment(string $line): string
{
    $out = '';
    $quote = '';
    $len = strlen($line);
    for ($i = 0; $i < $len; $i++) {
        $ch = $line[$i];
        if ($quote === '') {
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $out .= $ch;
            } elseif ($ch === '#') {
                break;
            } else {
                $out .= $ch;
            }
        } elseif ($quote === '"') {
            $out .= $ch;
            if ($ch === '\\' && $i + 1 < $len) {
                $out .= $line[++$i];
            } elseif ($ch === '"') {
                $quote = '';
            }
        } else {
            $out .= $ch;
            if ($ch === "'") {
                $quote = '';
            }
        }
    }
    return $out;
}

function gc_toml_find_equals(string $line): ?int
{
    $quote = '';
    $len = strlen($line);
    for ($i = 0; $i < $len; $i++) {
        $ch = $line[$i];
        if ($quote === '') {
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '=') {
                return $i;
            }
        } elseif ($quote === '"') {
            if ($ch === '\\') {
                $i++;
            } elseif ($ch === '"') {
                $quote = '';
            }
        } elseif ($ch === "'") {
            $quote = '';
        }
    }
    return null;
}

/**
 * 拆分数组内部元素（保持引号/转义语义）
 */
function gc_toml_split_array(string $inner): array
{
    $items = [];
    $buf = '';
    $quote = '';
    $len = strlen($inner);
    for ($i = 0; $i < $len; $i++) {
        $ch = $inner[$i];
        if ($quote === '') {
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $buf .= $ch;
            } elseif ($ch === ',') {
                $items[] = trim($buf);
                $buf = '';
            } else {
                $buf .= $ch;
            }
        } elseif ($quote === '"') {
            $buf .= $ch;
            if ($ch === '\\' && $i + 1 < $len) {
                $buf .= $inner[++$i];
            } elseif ($ch === '"') {
                $quote = '';
            }
        } else {
            $buf .= $ch;
            if ($ch === "'") {
                $quote = '';
            }
        }
    }
    if (trim($buf) !== '' || $items) {
        $items[] = trim($buf);
    }
    // 去掉尾部逗号产生的空项
    return array_values(array_filter($items, static function ($v) {
        return $v !== '';
    }));
}

function gc_toml_parse_value(string $raw)
{
    $raw = trim($raw);
    if ($raw === '') {
        throw new RuntimeException('TOML 值为空');
    }

    if ($raw[0] === '"') {
        if (substr($raw, -1) !== '"' || strlen($raw) < 2) {
            throw new RuntimeException('TOML 字符串格式错误');
        }
        $decoded = json_decode($raw, true);
        if (!is_string($decoded)) {
            throw new RuntimeException('TOML 字符串解析失败');
        }
        return $decoded;
    }

    if ($raw[0] === "'") {
        if (substr($raw, -1) !== "'" || strlen($raw) < 2) {
            throw new RuntimeException('TOML 字面量字符串格式错误');
        }
        return substr($raw, 1, -1);
    }

    if ($raw === 'true') {
        return true;
    }
    if ($raw === 'false') {
        return false;
    }

    if ($raw[0] === '[') {
        if (substr($raw, -1) !== ']') {
            throw new RuntimeException('TOML 数组格式错误');
        }
        $inner = trim(substr($raw, 1, -1));
        if ($inner === '') {
            return [];
        }
        $parts = gc_toml_split_array($inner);
        $result = [];
        foreach ($parts as $part) {
            $result[] = gc_toml_parse_value($part);
        }
        return $result;
    }

    if (preg_match('/^[+-]?\d+$/', $raw)) {
        return (int)$raw;
    }
    if (preg_match('/^[+-]?\d+\.\d+$/', $raw)) {
        return (float)$raw;
    }

    throw new RuntimeException('TOML 无法解析的值：' . $raw);
}

/**
 * @return array<string, array<string, mixed>>
 */
function gc_toml_parse(string $text): array
{
    $result = [];
    $section = null;
    $lines = preg_split('/\r\n|\r|\n/', $text);
    if ($lines === false) {
        return [];
    }
    $lineNo = 0;
    foreach ($lines as $line) {
        $lineNo++;
        $clean = trim(gc_toml_strip_comment($line));
        if ($clean === '') {
            continue;
        }
        if ($clean[0] === '[') {
            if (substr($clean, -1) !== ']') {
                throw new RuntimeException('TOML 表头格式错误（第 ' . $lineNo . ' 行）');
            }
            $name = trim(substr($clean, 1, -1));
            if ($name === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $name)) {
                throw new RuntimeException('TOML 表头名称非法（第 ' . $lineNo . ' 行）');
            }
            // 仅支持一级表（本项目设置文件都是 [section]）
            $section = $name;
            if (!isset($result[$section]) || !is_array($result[$section])) {
                $result[$section] = [];
            }
            continue;
        }
        $eq = gc_toml_find_equals($clean);
        if ($eq === null) {
            throw new RuntimeException('TOML 缺少等号（第 ' . $lineNo . ' 行）');
        }
        $key = trim(substr($clean, 0, $eq));
        $valRaw = trim(substr($clean, $eq + 1));
        if ($key === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            throw new RuntimeException('TOML 键名非法（第 ' . $lineNo . ' 行）');
        }
        $value = gc_toml_parse_value($valRaw);
        if ($section === null) {
            $result[$key] = $value;
        } else {
            $result[$section][$key] = $value;
        }
    }
    return $result;
}

function gc_toml_encode_value($value): string
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if (is_int($value)) {
        return (string)$value;
    }
    if (is_float($value)) {
        return (string)$value;
    }
    if (is_string($value)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded === false ? '""' : $encoded;
    }
    if (is_array($value)) {
        if (count($value) === 0) {
            return '[]';
        }
        $isList = array_keys($value) === range(0, count($value) - 1);
        if (!$isList) {
            // 不支持内联表/嵌套对象，退化为空数组
            return '[]';
        }
        $parts = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                continue;
            }
            $parts[] = gc_toml_encode_value($item);
        }
        return '[' . implode(', ', $parts) . ']';
    }
    return '""';
}

function gc_toml_encode(array $data): string
{
    $lines = [];
    foreach ($data as $section => $values) {
        if (!is_array($values)) {
            continue;
        }
        $lines[] = '[' . $section . ']';
        foreach ($values as $key => $value) {
            if (!preg_match('/^[A-Za-z0-9_-]+$/', (string)$key)) {
                continue;
            }
            $lines[] = $key . ' = ' . gc_toml_encode_value($value);
        }
        $lines[] = '';
    }
    return implode("\n", $lines);
}
