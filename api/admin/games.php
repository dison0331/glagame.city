<?php
/**
 * /api/admin/games.php
 * 管理员：游戏数据持久化（受控写入 data/all.json 与 data/hot.json）
 *  GET    → { games: Game[], hot: Game[] }
 *  POST   → 新增游戏 { name, img?, author, desc, link } → 201 { game, games, hot }
 *  PUT    → 修改游戏 { originalName, name, img?, author, desc, link } → { game, originalName, games, hot }
 *  DELETE → 删除游戏 { name } 或 { names: [] } → { removed, games, hot }
 * 字段固定为 name / img / author / desc / link 五个字符串
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

$actor = gc_require_admin();
$method = gc_request_method();

try {
    if ($method === 'GET') {
        $store = gc_games_get_store();
        gc_ok([
            'games' => $store['all'],
            'hot' => $store['hot'],
        ]);
    }

    if ($method === 'POST') {
        gc_require_same_origin();
        $input = gc_read_input();
        $result = gc_games_create($input);
        gc_risk_log(
            'admin_game_created',
            'by=' . (int)$actor['id'] . ';name=' . (string)$result['game']['name'],
            null,
            (int)$actor['id']
        );
        gc_ok([
            'message' => '游戏已新增',
            'game' => $result['game'],
            'games' => $result['all'],
            'hot' => $result['hot'],
        ], 201);
    }

    if ($method === 'PUT') {
        gc_require_same_origin();
        $input = gc_read_input();
        $originalName = trim((string)($input['originalName'] ?? ''));
        $result = gc_games_update($originalName, $input);
        gc_risk_log(
            'admin_game_updated',
            'by=' . (int)$actor['id'] . ';original=' . (string)$result['originalName']
                . ';name=' . (string)$result['game']['name']
                . ';renamed=' . ($result['renamed'] ? '1' : '0'),
            null,
            (int)$actor['id']
        );
        gc_ok([
            'message' => '游戏已保存',
            'game' => $result['game'],
            'originalName' => $result['originalName'],
            'games' => $result['all'],
            'hot' => $result['hot'],
        ]);
    }

    if ($method === 'DELETE') {
        gc_require_same_origin();
        $input = gc_read_input();
        $names = [];
        if (isset($input['names']) && is_array($input['names'])) {
            $names = $input['names'];
        } elseif (isset($input['name'])) {
            $names = [$input['name']];
        } elseif (isset($_GET['name'])) {
            $names = [(string)$_GET['name']];
        }
        $result = gc_games_delete($names);
        gc_risk_log(
            'admin_game_deleted',
            'by=' . (int)$actor['id'] . ';names=' . implode(',', $result['removed']),
            null,
            (int)$actor['id']
        );
        gc_ok([
            'message' => '游戏已删除',
            'removed' => $result['removed'],
            'games' => $result['all'],
            'hot' => $result['hot'],
        ]);
    }

    header('Allow: GET, POST, PUT, DELETE');
    gc_fail('不支持的请求方法', 405, 'method_not_allowed');
} catch (GcGamesException $e) {
    gc_fail($e->getMessage(), (int)$e->httpStatus, (string)$e->errorCode);
} catch (Throwable $e) {
    error_log('[gc-games] ' . $method . ' 失败：' . $e->getMessage());
    gc_fail('游戏数据操作失败：' . $e->getMessage(), 500, 'games_storage_error');
}
