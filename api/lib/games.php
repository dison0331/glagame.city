<?php
/**
 * 游戏 / 热门数据持久化（受控写入 data/all.json 与 data/hot.json）
 * - 管理员接口专用；所有写操作在 api/storage/games.lock 文件锁内串行执行
 * - 写入前备份到 api/storage/backups/（保留最近 20 份），临时文件 + rename 原子替换
 * - 游戏字段固定为 name / img / author / desc / link 五个字符串
 * 兼容 PHP 7.4+
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

class GcGamesException extends RuntimeException
{
    public $httpStatus;
    public $errorCode;

    public function __construct(string $message, int $httpStatus = 400, string $errorCode = 'validation_error')
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
    }
}

function gc_games_root_dir(): string
{
    return dirname(__DIR__, 2);
}

function gc_games_data_dir(): string
{
    return gc_games_root_dir() . '/data';
}

function gc_games_all_path(): string
{
    return gc_games_data_dir() . '/all.json';
}

function gc_games_hot_path(): string
{
    return gc_games_data_dir() . '/hot.json';
}

function gc_games_storage_dir(): string
{
    return dirname(__DIR__) . '/storage';
}

function gc_games_lock_path(): string
{
    return gc_games_storage_dir() . '/games.lock';
}

function gc_games_backup_dir(): string
{
    return gc_games_storage_dir() . '/backups';
}

function gc_games_default_img(): string
{
    return 'assets/img/placeholder.svg';
}

/**
 * 在游戏数据写锁内执行回调（flock 独占）
 */
function gc_games_with_lock(callable $fn)
{
    $dir = gc_games_storage_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('无法创建 api/storage 目录');
    }
    $lockPath = gc_games_lock_path();
    $handle = @fopen($lockPath, 'c');
    if (!$handle) {
        throw new RuntimeException('无法打开游戏数据锁文件，请检查 api/storage 目录权限');
    }
    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        throw new RuntimeException('无法锁定游戏数据文件，请稍后重试');
    }
    try {
        return $fn();
    } finally {
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }
}

function gc_games_canonical_read_record(array $item): array
{
    return [
        'name' => trim((string)($item['name'] ?? '')),
        'img' => trim((string)($item['img'] ?? '')),
        'author' => trim((string)($item['author'] ?? '')),
        'desc' => trim((string)($item['desc'] ?? '')),
        'link' => trim((string)($item['link'] ?? '')),
    ];
}

/**
 * 读取 data/*.json 列表；兼容顶层数组或 { games: [] } 包装
 */
function gc_games_read_list_file(string $path, string $label): array
{
    if (!is_file($path)) {
        throw new RuntimeException($label . ' 不存在');
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException('无法读取 ' . $label);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException($label . ' 不是合法的 JSON 数据');
    }
    if (isset($data['games']) && is_array($data['games'])) {
        $data = $data['games'];
    }
    $out = [];
    foreach ($data as $item) {
        if (!is_array($item)) {
            throw new RuntimeException($label . ' 中存在格式不正确的记录');
        }
        $record = gc_games_canonical_read_record($item);
        if ($record['name'] === '') {
            throw new RuntimeException($label . ' 中存在缺少名称的记录');
        }
        $out[] = $record;
    }
    return $out;
}

/**
 * 读取当前完整数据（all + hot，hot 以 all 中的最新记录为准并保持 hot.json 顺序）
 */
function gc_games_read_store(): array
{
    $all = gc_games_read_list_file(gc_games_all_path(), 'data/all.json');
    $allMap = [];
    foreach ($all as $g) {
        $key = 'n:' . $g['name'];
        if (isset($allMap[$key])) {
            throw new RuntimeException('data/all.json 中存在重复游戏名称：' . $g['name']);
        }
        $allMap[$key] = $g;
    }
    $hotRaw = is_file(gc_games_hot_path())
        ? gc_games_read_list_file(gc_games_hot_path(), 'data/hot.json')
        : [];
    $hot = [];
    $seen = [];
    foreach ($hotRaw as $h) {
        $key = 'n:' . $h['name'];
        if (isset($seen[$key]) || !isset($allMap[$key])) {
            continue;
        }
        $seen[$key] = true;
        $hot[] = $allMap[$key];
    }
    return ['all' => $all, 'hot' => $hot];
}

function gc_games_text_field($value, string $label, int $max, bool $required, bool $allowNewlines = false): string
{
    if (is_array($value) || is_object($value)) {
        throw new GcGamesException($label . '格式不正确', 400, 'validation_error');
    }
    $text = trim((string)($value ?? ''));
    if ($required && $text === '') {
        throw new GcGamesException('请填写' . $label, 400, 'validation_error');
    }
    if (strpos($text, "\0") !== false) {
        throw new GcGamesException($label . '包含非法字符', 400, 'validation_error');
    }
    if (!$allowNewlines && preg_match('/[\r\n\t\x00-\x1F\x7F]/', $text)) {
        throw new GcGamesException($label . '不能包含换行或控制字符', 400, 'validation_error');
    }
    if (mb_strlen($text, 'UTF-8') > $max) {
        throw new GcGamesException($label . '不能超过 ' . $max . ' 个字符', 400, 'validation_error');
    }
    return $text;
}

/**
 * 校验链接 / 图片地址：仅允许 http(s):// 或站内绝对路径 / 安全相对路径
 */
function gc_games_url_field($value, string $label, int $max, bool $allowEmpty, string $default): string
{
    if (is_array($value) || is_object($value)) {
        throw new GcGamesException($label . '格式不正确', 400, 'validation_error');
    }
    $url = trim((string)($value ?? ''));
    if ($url === '') {
        if ($allowEmpty) {
            return $default;
        }
        throw new GcGamesException('请填写' . $label, 400, 'validation_error');
    }
    if (mb_strlen($url, 'UTF-8') > $max) {
        throw new GcGamesException($label . '不能超过 ' . $max . ' 个字符', 400, 'validation_error');
    }
    if (preg_match('/[\x00-\x1F\x7F\s<>"]/', $url) || strpos($url, '\\') !== false) {
        throw new GcGamesException($label . '格式不正确', 400, 'validation_error');
    }
    if (preg_match('#^https?://#i', $url)) {
        $parts = @parse_url($url);
        if (!$parts || empty($parts['host']) || empty($parts['scheme'])) {
            throw new GcGamesException($label . '格式不正确', 400, 'validation_error');
        }
        return $url;
    }
    if (strpos($url, '//') === 0) {
        throw new GcGamesException($label . '仅支持 http(s):// 或站内路径', 400, 'validation_error');
    }
    if ($url[0] === '/') {
        return $url;
    }
    // 相对路径：禁止协议/查询/片段与目录穿越，允许站内 assets 等路径
    if (strpos($url, ':') !== false || preg_match('#(^|/)\.\.(/|$)#', $url) || preg_match('/[?#]/', $url)) {
        throw new GcGamesException($label . '仅支持 http(s):// 或站内路径', 400, 'validation_error');
    }
    return $url;
}

/**
 * 校验并规范化游戏写入数据
 */
function gc_games_validate_payload(array $input): array
{
    return [
        'name' => gc_games_text_field($input['name'] ?? '', '游戏名称', 100, true),
        'img' => gc_games_url_field($input['img'] ?? '', '封面地址', 1000, true, gc_games_default_img()),
        'author' => gc_games_text_field($input['author'] ?? '', '作者', 100, true),
        'desc' => gc_games_text_field($input['desc'] ?? '', '简介', 2000, true, true),
        'link' => gc_games_url_field($input['link'] ?? '', '跳转链接', 1000, false, ''),
    ];
}

function gc_games_encode_json(array $list): string
{
    $json = json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('游戏数据 JSON 编码失败');
    }
    return $json . "\n";
}

/**
 * 备份当前 data/all.json 与 data/hot.json 到 api/storage/backups/（保留最近 20 份）
 */
function gc_games_backup_current(): array
{
    $backupDir = gc_games_backup_dir();
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
        throw new RuntimeException('无法创建游戏数据备份目录，请检查 api/storage 写入权限');
    }
    if (!is_writable($backupDir)) {
        throw new RuntimeException('游戏数据备份目录不可写，请检查 api/storage 权限');
    }
    $stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $result = ['all' => null, 'hot' => null];
    $sources = ['all' => gc_games_all_path(), 'hot' => gc_games_hot_path()];
    foreach ($sources as $key => $src) {
        if (!is_file($src)) {
            continue;
        }
        $dst = $backupDir . '/' . $key . '-' . $stamp . '.json';
        if (!@copy($src, $dst)) {
            throw new RuntimeException('备份游戏数据失败，请检查 api/storage 写入权限');
        }
        @chmod($dst, 0600);
        $result[$key] = $dst;
    }
    // 清理旧的备份组（按文件名时间排序保留最后 20 组）
    $allBackups = glob($backupDir . '/all-*.json');
    if (is_array($allBackups)) {
        sort($allBackups, SORT_STRING);
        $excess = count($allBackups) - 20;
        if ($excess > 0) {
            for ($i = 0; $i < $excess; $i++) {
                $base = basename($allBackups[$i]);
                $suffix = substr($base, 4);
                @unlink($allBackups[$i]);
                @unlink($backupDir . '/hot-' . $suffix);
            }
        }
    }
    return $result;
}

function gc_games_write_temp_file(string $path, string $content): void
{
    $bytes = @file_put_contents($path, $content, LOCK_EX);
    if ($bytes === false || $bytes !== strlen($content)) {
        @unlink($path);
        throw new RuntimeException('写入游戏数据临时文件失败');
    }
    @chmod($path, 0644);
}

/**
 * 保存完整数据：校验/同步热门列表、备份、双文件临时写入后 rename 替换
 * @param array $all 游戏记录数组
 * @param array $hotNames 热门游戏名称数组（顺序即展示顺序）
 */
function gc_games_save_store(array $all, array $hotNames): array
{
    $dataDir = gc_games_data_dir();
    if (!is_dir($dataDir)) {
        throw new RuntimeException('data 目录不存在');
    }
    if (!is_writable($dataDir)) {
        throw new RuntimeException('data 目录不可写，请检查站点文件权限');
    }
    $allPath = gc_games_all_path();
    $hotPath = gc_games_hot_path();
    if ((is_file($allPath) && !is_writable($allPath)) || (is_file($hotPath) && !is_writable($hotPath))) {
        throw new RuntimeException('游戏数据文件不可写，请检查 data/*.json 权限');
    }

    $allMap = [];
    $allOut = [];
    foreach ($all as $g) {
        if (!is_array($g)) {
            throw new RuntimeException('游戏数据格式不正确');
        }
        $name = trim((string)($g['name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('游戏数据存在空名称');
        }
        $key = 'n:' . $name;
        if (isset($allMap[$key])) {
            throw new RuntimeException('游戏数据存在重复名称：' . $name);
        }
        $record = [
            'name' => $name,
            'img' => (string)($g['img'] ?? ''),
            'author' => (string)($g['author'] ?? ''),
            'desc' => (string)($g['desc'] ?? ''),
            'link' => (string)($g['link'] ?? ''),
        ];
        $allMap[$key] = $record;
        $allOut[] = $record;
    }

    $hotOut = [];
    $seen = [];
    foreach ($hotNames as $item) {
        $name = is_array($item) ? trim((string)($item['name'] ?? '')) : trim((string)$item);
        if ($name === '') {
            continue;
        }
        $key = 'n:' . $name;
        if (isset($seen[$key])) {
            continue;
        }
        if (!isset($allMap[$key])) {
            throw new RuntimeException('热门列表包含不存在的游戏：' . $name);
        }
        $seen[$key] = true;
        $hotOut[] = $allMap[$key];
    }

    $allJson = gc_games_encode_json($allOut);
    $hotJson = gc_games_encode_json($hotOut);

    $backup = gc_games_backup_current();
    $tmpAll = $allPath . '.tmp.' . bin2hex(random_bytes(6));
    $tmpHot = $hotPath . '.tmp.' . bin2hex(random_bytes(6));
    try {
        gc_games_write_temp_file($tmpAll, $allJson);
        gc_games_write_temp_file($tmpHot, $hotJson);
        if (!@rename($tmpAll, $allPath)) {
            throw new RuntimeException('写入 data/all.json 失败');
        }
        if (!@rename($tmpHot, $hotPath)) {
            throw new RuntimeException('写入 data/hot.json 失败');
        }
    } catch (Throwable $e) {
        @unlink($tmpAll);
        @unlink($tmpHot);
        // 写失败时尽量用刚生成的备份恢复，避免两个文件处于不一致状态
        if (!empty($backup['all']) && is_file($backup['all'])) {
            @copy($backup['all'], $allPath);
        }
        if (!empty($backup['hot']) && is_file($backup['hot'])) {
            @copy($backup['hot'], $hotPath);
        }
        throw $e;
    }

    return ['all' => $allOut, 'hot' => $hotOut];
}

function gc_games_hot_names(array $hot): array
{
    $names = [];
    foreach ($hot as $h) {
        $name = is_array($h) ? (string)($h['name'] ?? '') : (string)$h;
        if ($name !== '') {
            $names[] = $name;
        }
    }
    return $names;
}

function gc_games_validate_hot_names($names, array $all): array
{
    if (!is_array($names)) {
        throw new GcGamesException('热门列表格式不正确', 400, 'validation_error');
    }
    if (count($names) > 1000) {
        throw new GcGamesException('热门列表数量过多', 400, 'validation_error');
    }
    $allMap = [];
    foreach ($all as $g) {
        $allMap['n:' . $g['name']] = true;
    }
    $out = [];
    $seen = [];
    foreach ($names as $value) {
        if (is_array($value) || is_object($value)) {
            throw new GcGamesException('热门列表格式不正确', 400, 'validation_error');
        }
        $name = trim((string)$value);
        if ($name === '') {
            throw new GcGamesException('热门列表包含空名称', 400, 'validation_error');
        }
        $key = 'n:' . $name;
        if (isset($seen[$key])) {
            throw new GcGamesException('热门列表存在重复游戏：' . $name, 400, 'duplicate_hot_game');
        }
        if (!isset($allMap[$key])) {
            throw new GcGamesException('热门列表包含不存在的游戏：' . $name, 400, 'unknown_game');
        }
        $seen[$key] = true;
        $out[] = $name;
    }
    return $out;
}

function gc_games_get_store(): array
{
    return gc_games_with_lock(function () {
        return gc_games_read_store();
    });
}

function gc_games_create(array $input): array
{
    return gc_games_with_lock(function () use ($input) {
        $store = gc_games_read_store();
        $game = gc_games_validate_payload($input);
        foreach ($store['all'] as $g) {
            if ($g['name'] === $game['name']) {
                throw new GcGamesException('游戏名称已存在，请更换名称', 409, 'duplicate_name');
            }
        }
        $all = $store['all'];
        $all[] = $game;
        $saved = gc_games_save_store($all, gc_games_hot_names($store['hot']));
        return [
            'game' => $game,
            'all' => $saved['all'],
            'hot' => $saved['hot'],
        ];
    });
}

function gc_games_update(string $originalName, array $input): array
{
    $originalName = trim($originalName);
    if ($originalName === '') {
        throw new GcGamesException('缺少原游戏名称', 400, 'validation_error');
    }
    return gc_games_with_lock(function () use ($originalName, $input) {
        $store = gc_games_read_store();
        $idx = -1;
        foreach ($store['all'] as $i => $g) {
            if ($g['name'] === $originalName) {
                $idx = $i;
                break;
            }
        }
        if ($idx < 0) {
            throw new GcGamesException('游戏不存在：' . $originalName, 404, 'game_not_found');
        }
        $game = gc_games_validate_payload($input);
        if ($game['name'] !== $originalName) {
            foreach ($store['all'] as $i => $g) {
                if ($i !== $idx && $g['name'] === $game['name']) {
                    throw new GcGamesException('游戏名称已存在，请更换名称', 409, 'duplicate_name');
                }
            }
        }
        $all = $store['all'];
        $all[$idx] = $game;
        $hotNames = [];
        $hotUpdated = false;
        foreach ($store['hot'] as $h) {
            if ($h['name'] === $originalName) {
                $hotNames[] = $game['name'];
                $hotUpdated = true;
            } else {
                $hotNames[] = $h['name'];
            }
        }
        $saved = gc_games_save_store($all, $hotNames);
        return [
            'game' => $game,
            'originalName' => $originalName,
            'renamed' => $game['name'] !== $originalName,
            'hotUpdated' => $hotUpdated,
            'all' => $saved['all'],
            'hot' => $saved['hot'],
        ];
    });
}

function gc_games_delete(array $names): array
{
    $clean = [];
    foreach ($names as $value) {
        if (is_array($value) || is_object($value)) {
            throw new GcGamesException('游戏名称格式不正确', 400, 'validation_error');
        }
        $name = trim((string)$value);
        if ($name !== '') {
            $clean[] = $name;
        }
    }
    $clean = array_values(array_unique($clean));
    if (!$clean) {
        throw new GcGamesException('请选择要删除的游戏', 400, 'validation_error');
    }
    return gc_games_with_lock(function () use ($clean) {
        $store = gc_games_read_store();
        $exists = [];
        foreach ($store['all'] as $g) {
            $exists['n:' . $g['name']] = true;
        }
        $removed = [];
        foreach ($clean as $name) {
            if (isset($exists['n:' . $name])) {
                $removed[] = $name;
            }
        }
        if (!$removed) {
            throw new GcGamesException('指定的游戏不存在', 404, 'game_not_found');
        }
        $removeMap = [];
        foreach ($removed as $name) {
            $removeMap['n:' . $name] = true;
        }
        $all = [];
        foreach ($store['all'] as $g) {
            if (!isset($removeMap['n:' . $g['name']])) {
                $all[] = $g;
            }
        }
        $hotNames = [];
        foreach ($store['hot'] as $h) {
            if (!isset($removeMap['n:' . $h['name']])) {
                $hotNames[] = $h['name'];
            }
        }
        $saved = gc_games_save_store($all, $hotNames);
        return [
            'removed' => $removed,
            'all' => $saved['all'],
            'hot' => $saved['hot'],
        ];
    });
}

function gc_games_set_hot($names): array
{
    return gc_games_with_lock(function () use ($names) {
        $store = gc_games_read_store();
        $hotNames = gc_games_validate_hot_names($names, $store['all']);
        $saved = gc_games_save_store($store['all'], $hotNames);
        return [
            'all' => $saved['all'],
            'hot' => $saved['hot'],
        ];
    });
}
