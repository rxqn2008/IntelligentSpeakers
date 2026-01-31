<?php
/**
 * 天猫精灵
 *
 * @author zhusaidong [zhusaidong@gmail.com]
 */
namespace Zhusaidong\IntelligentSpeakers\Aligenie;

use Zhusaidong\IntelligentSpeakers\Speakers;
use Zhusaidong\IntelligentSpeakers\Aligenie\Request as AliGenieRequest;
use Exception;

class AliGenie extends Speakers
{
	private $privateKey = NULL;
	
	/**
	 * AliGenie constructor.
	 *
	 * @param null $privateKey
	 * @param bool $debug
	 */
	public function __construct($privateKey = NULL, $debug = FALSE)
	{
		$this->privateKey = $privateKey;
		
		$this->request = new AliGenieRequest;
		
		parent::__construct($debug);
	}
	
	/**
	 * get private key from file
	 *
	 * @param string $privateKeyPath private key path
	 *
	 * @return string private key
	 */
	public static function getPrivateKeyFromFile(string $privateKeyPath) : string
	{
		return is_file($privateKeyPath) ? file_get_contents($privateKeyPath) : '';
	}
	
	/**
	 * privateKey decrypt
	 *
	 * @param string $data        data
	 * @param string $private_key private key
	 *
	 * @return string decrypted data
	 */
	private function privateKeyDecrypt($data, $private_key)
	{
		$decrypted = '';
		$pi_key    = openssl_pkey_get_private($private_key);
		if($pi_key === FALSE)
		{
			return FALSE;
		}
		// determine chunk size based on key bits (supports 2048/4096 etc.)
		$keyDetails = openssl_pkey_get_details($pi_key);
		$chunkSize = isset($keyDetails['bits']) ? intval($keyDetails['bits'] / 8) : 128;
		$plainData = str_split(base64_decode($data), $chunkSize);
		foreach($plainData as $chunk)
		{
			$str = '';
			if(@openssl_private_decrypt($chunk, $str, $pi_key) === FALSE)
			{
				return FALSE;
			}
			$decrypted .= $str;
		}
		
		return $decrypted;
	}
	
	/**
	 * get request
	 *
	 * @return AliGenie
	 * @throws Exception
	 */
	protected function __request()
	{
		$raw = file_get_contents('php://input');

		// 如果请求体为空或无法读取，记录上下文并抛出异常
		if($raw === FALSE || $raw === '')
		{
			$msg = date('Y-m-d H:i:s') . PHP_EOL . "Invalid or empty request body" . PHP_EOL . var_export(
				array('server' => $_SERVER, 'headers' => (function_exists('getallheaders') ? getallheaders() : array())),
				TRUE
			) . PHP_EOL . PHP_EOL;
			file_put_contents('speakers.log', $msg, FILE_APPEND);
			throw new \Exception('请求体为空或不是有效的 JSON');
		}

		$input = json_decode($raw, TRUE);
		if($input === NULL)
		{
			// 记录原始请求体和请求头，便于调试（始终写入日志以免被 debug 开关忽略）
			$msg = date('Y-m-d H:i:s') . PHP_EOL . "Invalid JSON in request body" . PHP_EOL . $raw . PHP_EOL . var_export(
				(function_exists('getallheaders') ? getallheaders() : array()), TRUE
			) . PHP_EOL . PHP_EOL;
			file_put_contents('speakers.log', $msg, FILE_APPEND);
			throw new \Exception('请求体不是有效的 JSON: ' . substr($raw, 0, 128));
		}
		
		//需要解密（仅当存在 securityQuery 且私钥配置时）
		if($this->privateKey != NULL && !empty($input['securityQuery']))
		{
			$deInput = $this->privateKeyDecrypt($input['securityQuery'], $this->privateKey);
			if($deInput === FALSE)
			{
				throw new Exception('解密失败');
			}
			$decoded = json_decode($deInput, TRUE);
			if($decoded === NULL || !is_array($decoded))
			{
				throw new Exception('解密后 JSON 解析失败');
			}
			$input = $decoded;
		}
		
		$this->setLog('request')->setLog($input);
		$this->request->handle($input);
		
		return $this;
	}
}
