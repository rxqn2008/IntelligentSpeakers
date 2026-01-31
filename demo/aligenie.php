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
