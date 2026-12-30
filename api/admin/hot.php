<?php
/**
 * /api/admin/hot.php
 * 管理员：热门推荐持久化（写入 data/hot.json，记录元数据取自 data/all.json）
 *  GET  → { hot: Game[] }
 *  PUT  { names: ["游戏名", ...] } → { message, hot, games }
 * 校验：名称不得重复且必须存在于 data/all.json；传入空数组表示清空热门
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

$actor = gc_require_admin();
$method = gc_request_method();

try {
    if ($method === 'GET') {
        $store = gc_games_get_store();
        gc_ok(['hot' => $store['hot']]);
    }

    if ($method === 'PUT') {
        gc_require_same_origin();
        $input = gc_read_input();
        if (!array_key_exists('names', $input)) {
            gc_fail('缺少热门列表 names', 400, 'validation_error');
        }
        $result = gc_games_set_hot($input['names']);
        gc_risk_log(
            'admin_hot_updated',
            'by=' . (int)$actor['id'] . ';count=' . count($result['hot'])
                . ';names=' . implode(',', array_map(static function ($g) {
                    return (string)$g['name'];
                }, $result['hot'])),
            null,
            (int)$actor['id']
        );
        gc_ok([
            'message' => '热门列表已保存',
            'games' => $result['all'],
            'hot' => $result['hot'],
        ]);
    }

    header('Allow: GET, PUT');
    gc_fail('不支持的请求方法', 405, 'method_not_allowed');
} catch (GcGamesException $e) {
    gc_fail($e->getMessage(), (int)$e->httpStatus, (string)$e->errorCode);
} catch (Throwable $e) {
    error_log('[gc-games] hot ' . $method . ' 失败：' . $e->getMessage());
    gc_fail('热门数据操作失败：' . $e->getMessage(), 500, 'games_storage_error');
}
