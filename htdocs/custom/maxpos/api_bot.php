<?php
if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');
if (!defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

require '../../main.inc.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!$user->admin && !$user->hasRight('produit', 'creer')) {
	http_response_code(403);
	echo json_encode(['ok' => false, 'error' => 'Acceso solo para Administradores']);
	exit;
}

$BOT_URL = 'http://127.0.0.1:3850';
$action = GETPOST('action', 'aZ09');

function bot_http_request($method, $url, $jsonPayload = null, $timeout = 25) {
	$opts = [
		'http' => [
			'method' => $method,
			'timeout' => $timeout,
			'ignore_errors' => true,
			'header' => "Accept: application/json\r\n",
		],
	];
	if ($jsonPayload !== null) {
		$opts['http']['header'] .= "Content-Type: application/json\r\n";
		$opts['http']['content'] = is_string($jsonPayload) ? $jsonPayload : json_encode($jsonPayload, JSON_UNESCAPED_UNICODE);
	}
	$ctx = stream_context_create($opts);
	$raw = @file_get_contents($url, false, $ctx);
	if ($raw === false) {
		return ['ok' => false, 'offline' => true, 'error' => 'El motor del Bot WhatsApp (puerto 3850) no está encendido.'];
	}
	$data = json_decode($raw, true);
	if (!is_array($data)) {
		return ['ok' => false, 'error' => 'Respuesta inválida del motor del bot.'];
	}
	return $data;
}

if ($action === 'status') {
	echo json_encode(bot_http_request('GET', $BOT_URL . '/status', null, 4), JSON_UNESCAPED_UNICODE);
	exit;
}

if ($action === 'test_search') {
	$q = GETPOST('q', 'alphanohtml');
	$pack = GETPOSTINT('pack');
	echo json_encode(bot_http_request('GET', $BOT_URL . '/test_search?q=' . rawurlencode($q) . '&pack=' . $pack, null, 6), JSON_UNESCAPED_UNICODE);
	exit;
}

if ($action === 'start_service') {
	// Check if already running
	$chk = bot_http_request('GET', $BOT_URL . '/status', null, 2);
	if (!empty($chk['ok'])) {
		echo json_encode(['ok' => true, 'message' => 'El motor del Bot ya está encendido.', 'status' => $chk], JSON_UNESCAPED_UNICODE);
		exit;
	}
	$isWin = (stripos(PHP_OS_FAMILY, 'Win') !== false);
	$relBotDir = realpath(__DIR__ . '/../../../maxpos_bot');
	$botDir = $relBotDir ?: ($isWin ? 'C:\\xampp\\htdocs\\dolibarr\\maxpos_bot' : '/var/www/maxahorro/maxpos_bot');
	if (!file_exists($botDir . DIRECTORY_SEPARATOR . 'server.js')) {
		echo json_encode(['ok' => false, 'error' => 'No se encontró server.js en ' . $botDir]);
		exit;
	}
	if ($isWin) {
		$nodeExe = 'node';
		$candidates = [
			'C:\\Users\\User\\.tools\\node-v22.23.4-win-x64\\node.exe',
			'C:\\Program Files\\nodejs\\node.exe',
		];
		foreach ($candidates as $c) {
			if (file_exists($c)) { $nodeExe = $c; break; }
		}
		$cmd = 'cmd /c start "" /B /D "' . $botDir . '" "' . $nodeExe . '" server.js > "' . $botDir . '\\bot_stdout.log" 2>&1';
		@pclose(@popen($cmd, 'r'));
	} else {
		// Linux VPS: intenta iniciar con node en segundo plano (o usar systemctl start maxpos-bot en SSH)
		$nodeExe = file_exists('/usr/bin/node') ? '/usr/bin/node' : 'node';
		$cmd = 'cd ' . escapeshellarg($botDir) . ' && nohup ' . escapeshellarg($nodeExe) . ' server.js > ' . escapeshellarg($botDir . '/bot_stdout.log') . ' 2>&1 &';
		@exec($cmd);
	}
	usleep(1200000);
	$chk2 = bot_http_request('GET', $BOT_URL . '/status', null, 3);
	if (!empty($chk2['ok'])) {
		echo json_encode(['ok' => true, 'message' => 'Motor del Bot encendido correctamente.', 'status' => $chk2], JSON_UNESCAPED_UNICODE);
	} else {
		echo json_encode(['ok' => false, 'error' => 'Se intentó iniciar el motor; espera 2 segundos y recarga estado, o ejecuta INICIAR_BOT_WHATSAPP.bat.']);
	}
	exit;
}

// POST actions proxy
$routeMap = [
	'config' => '/config',
	'toggle' => '/toggle',
	'connect' => '/connect',
	'disconnect' => '/disconnect',
	'pause_chat' => '/pause_chat',
	'simulate' => '/simulate',
];

if (isset($routeMap[$action])) {
	$payloadRaw = GETPOST('payload', 'none');
	$payload = $payloadRaw ? json_decode($payloadRaw, true) : null;
	if (!is_array($payload)) {
		$payload = $_POST;
		unset($payload['action'], $payload['token']);
	}
	$timeout = ($action === 'simulate') ? 45 : 15;
	echo json_encode(bot_http_request('POST', $BOT_URL . $routeMap[$action], $payload, $timeout), JSON_UNESCAPED_UNICODE);
	exit;
}

echo json_encode(['ok' => false, 'error' => 'Acción no válida: ' . $action]);
