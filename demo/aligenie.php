<?php
/**
 * 天猫精灵 demo
 *
 * @author zhusaidong [zhusaidong@gmail.com]
 */

require('../vendor/autoload.php');

// 生产环境不要输出 PHP 错误到响应体，避免污染 JSON
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);

use Zhusaidong\IntelligentSpeakers\Aligenie\AliGenie;
use Zhusaidong\IntelligentSpeakers\Aligenie\Response;

// 启用调试日志（可通过环境变量 ALIGENIE_DEBUG=1 或 ?debug=1 打开）
$debug = getenv('ALIGENIE_DEBUG') === '1' || (isset($_GET['debug']) && $_GET['debug'] == '1');

try
{
	$aligenie = new AliGenie(AliGenie::getPrivateKeyFromFile('private_key'), $debug);

	$request = $aligenie->getRequest();

	$response = new Response();

	// --- 简单文件会话存储（仅示例） ---
	function session_get($sessionId)
	{
		$dir = __DIR__ . '/sessions';
		if(!is_dir($dir)) mkdir($dir, 0755, true);
		$file = $dir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $sessionId) . '.json';
		if(!is_file($file)) return NULL;
		$raw = file_get_contents($file);
		$data = json_decode($raw, TRUE);
		if(!$data) return NULL;
		if(isset($data['expire']) && time() > $data['expire']) { @unlink($file); return NULL; }
		return $data['data'] ?? NULL;
	}

	function session_set($sessionId, $data, $ttl = 300)
	{
		$dir = __DIR__ . '/sessions';
		if(!is_dir($dir)) mkdir($dir, 0755, true);
		$file = $dir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $sessionId) . '.json';
		$payload = ['expire' => time() + $ttl, 'data' => $data];
		file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE));
	}

	function session_clear($sessionId)
	{
		$file = __DIR__ . '/sessions/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $sessionId) . '.json';
		if(is_file($file)) @unlink($file);
	}
	// --- end session store ---

	$sessionId = $request->sessionId;
	$session = $sessionId ? session_get($sessionId) : NULL;

	// 如果正在等待 slot（如 waiting_for = 'target'），优先处理补槽
	if(!empty($session) && !empty($session['waiting_for']) && $session['waiting_for'] === 'target')
	{
		$target = trim((string)$request->utterance);
		if($target !== '')
		{
			$response->toText("已记住目标：{$target}，接下来我会执行相关操作。");
			session_clear($sessionId);
			$aligenie->response($response);
		}
		else
		{
			$response->toText('没听清楚，请再说一次目标是什么？');
			$response->setAskedInfos('target', 1001);
			$aligenie->response($response);
		}
	}

	switch($request->intentName)
	{
		case '你好':
			$response->toText('你好，测试用户');
			break;

		// 天猫/阿里常用的欢迎意图
		case 'welcome':
		case '欢迎':
			$response->toText('欢迎使用本技能，您可以说："帮助" 查看更多功能。');
			break;

		// 启动一个示例多轮槽位询问（示例意图：start_multi）
		case 'start_multi':
			// 记录会话，等待用户输入 target 槽
			if($sessionId)
			{
				session_set($sessionId, ['waiting_for' => 'target'], 300);
			}
			$response->toText('好的，请告诉我目标是什么？');
			$response->setAskedInfos('target', 1001);
			break;
	}

	$aligenie->response($response);
}
catch(\Throwable $e)
{
	// 记录完整异常到日志，便于排查
	$msg = date('Y-m-d H:i:s') . PHP_EOL . get_class($e) . ': ' . $e->getMessage() . PHP_EOL . $e->getTraceAsString() . PHP_EOL . PHP_EOL;
	file_put_contents('speakers.log', $msg, FILE_APPEND);

	header('Content-Type: application/json; charset=utf-8');
	http_response_code(200);
	echo json_encode([
		'returnCode' => -1,
		'returnValue' => [
			'resultType' => 'RESULT',
			'properties' => [],
			'askedInfos' => [],
			'executeCode' => 'EXECUTE_ERROR',
			'reply' => '服务器遇到点状况，123正在修复~',
		],
	], JSON_UNESCAPED_UNICODE);
	exit;
}
