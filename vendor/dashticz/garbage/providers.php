<?php

/* Garbage providers of the garbage bridge (index.php) that need more than one
   request: Burgerportaal and Reinis. Kept in their own file so the parsing
   helpers can be tested without running the bridge. They use report() of
   index.php and dashticz_http_request() of security.php. */

// ---------------------------------------------------------------------------
// Burgerportaal
// ---------------------------------------------------------------------------

function burgerportaalOrganisations() {
	return array(
		'assen' => '138204213565303512',
		'bar' => '138204213564933497',
		'bat' => '452048812597339353',
		'breda' => '452048812597352613',
		'groningen' => '452048812597326549',
		'rmn' => '138204213564933597',
		'utrecht' => '452048812597339479',
	);
}

// Public Firebase Web API key of the Burgerportaal web/app client. It
// identifies the Firebase project, not the caller.
function burgerportaalFirebaseKey() {
	return 'AIzaSyA6NkRqJypTfP-cjWzrZNFJzPUbBaGjOdk';
}

function burgerportaalApi() {
	return 'https://europe-west3-burgerportaal-production.cloudfunctions.net/exposed';
}

function burgerportaalTokenFile() {
	return sys_get_temp_dir() . '/dashticz_burgerportaal_token.json';
}

// An anonymous Firebase id token. It is kept in a temp file and refreshed
// with the refresh token, so not every request creates a new anonymous user.
function burgerportaalIdToken() {
	$file = burgerportaalTokenFile();
	$saved = @json_decode(@file_get_contents($file), true);
	if (is_array($saved) && !empty($saved['idToken']) && !empty($saved['expires']) && $saved['expires'] > time() + 60) {
		return $saved['idToken'];
	}
	$token = null;
	if (is_array($saved) && !empty($saved['refreshToken'])) {
		$res = dashticz_http_request(
			'https://securetoken.googleapis.com/v1/token?key=' . burgerportaalFirebaseKey(),
			array(
				'post' => true,
				'body' => 'grant_type=refresh_token&refresh_token=' . rawurlencode($saved['refreshToken']),
				'headers' => array('Content-Type: application/x-www-form-urlencoded'),
				'connectTimeout' => 15,
				'timeout' => 30,
			)
		);
		$data = json_decode($res['body'], true);
		if ($res['status'] == 200 && !empty($data['id_token'])) {
			$token = array(
				'idToken' => $data['id_token'],
				'refreshToken' => isset($data['refresh_token']) ? $data['refresh_token'] : $saved['refreshToken'],
				'expires' => time() + (isset($data['expires_in']) ? (int) $data['expires_in'] : 3600),
			);
		}
	}
	if (!$token) {
		$res = dashticz_http_request(
			'https://www.googleapis.com/identitytoolkit/v3/relyingparty/signupNewUser?key=' . burgerportaalFirebaseKey(),
			array(
				'post' => true,
				'body' => '',
				'headers' => array('Content-Length: 0'),
				'connectTimeout' => 15,
				'timeout' => 30,
			)
		);
		$data = json_decode($res['body'], true);
		if (empty($data['idToken'])) {
			report('Burgerportaal: could not sign in', 'info');
			return '';
		}
		$token = array(
			'idToken' => $data['idToken'],
			'refreshToken' => isset($data['refreshToken']) ? $data['refreshToken'] : '',
			'expires' => time() + (isset($data['expiresIn']) ? (int) $data['expiresIn'] : 3600),
		);
	}
	if (@file_put_contents($file, json_encode($token)) !== false) {
		@chmod($file, 0600);
	}
	return $token['idToken'];
}

function burgerportaalGetJson($url, $idToken) {
	$res = dashticz_http_request($url, array(
		'headers' => array('Authorization: ' . $idToken, 'Accept: application/json'),
		'connectTimeout' => 15,
		'timeout' => 30,
	));
	if ($res['failed'] || $res['status'] != 200) {
		report('Burgerportaal: HTTP ' . $res['status'], 'info');
		return null;
	}
	return json_decode($res['body'], true);
}

function getBurgerportaalDates($sub, $params) {
	$organisations = burgerportaalOrganisations();
	$sub = strtolower(trim((string) $sub));
	if (!isset($organisations[$sub])) {
		report('Burgerportaal: unknown organisation ' . $sub, 'info');
		return array();
	}
	$org = $organisations[$sub];
	$idToken = burgerportaalIdToken();
	if (!$idToken) {
		return array();
	}
	$zipcode = strtoupper(str_replace(' ', '', isset($params['zipcode']) ? (string) $params['zipcode'] : ''));
	$nr = isset($params['nr']) ? trim((string) $params['nr']) : '';
	$addition = strtoupper(isset($params['t']) ? trim((string) $params['t']) : '');
	$addresses = burgerportaalGetJson(
		burgerportaalApi() . '/organisations/' . $org . '/address?zipcode=' . rawurlencode($zipcode) . '&housenumber=' . rawurlencode($nr),
		$idToken
	);
	if (!is_array($addresses) || empty($addresses)) {
		report('Burgerportaal: address not found', 'info');
		return array();
	}
	$addressId = '';
	foreach ($addresses as $address) {
		if (is_array($address) && isset($address['addressId']) && strtoupper((string) (isset($address['addition']) ? $address['addition'] : '')) === $addition) {
			$addressId = $address['addressId'];
			break;
		}
	}
	if ($addressId === '' && is_array($addresses[0]) && isset($addresses[0]['addressId'])) {
		$addressId = $addresses[0]['addressId'];
	}
	if ($addressId === '') {
		return array();
	}
	$calendar = burgerportaalGetJson(
		burgerportaalApi() . '/organisations/' . $org . '/address/' . rawurlencode($addressId) . '/calendar',
		$idToken
	);
	return burgerportaalCalendarToDates($calendar);
}

// The calendar is a list of {fraction, collectionDate}.
function burgerportaalCalendarToDates($calendar) {
	$allDates = array();
	if (!is_array($calendar)) {
		return $allDates;
	}
	foreach ($calendar as $record) {
		if (!is_array($record) || empty($record['fraction']) || empty($record['collectionDate'])) {
			continue;
		}
		$date = substr((string) $record['collectionDate'], 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			$allDates[$date][(string) $record['fraction']] = $date;
		}
	}
	return $allDates;
}

// ---------------------------------------------------------------------------
// Reinis
// ---------------------------------------------------------------------------

// The new reinis.nl (Scoop, Next.js) only gives the calendar link after the
// server action "ensureAnonSessionAction" has set a session cookie for the
// address. The id of that action changes with every build of the site, so it
// is looked up in /postcode and the JS chunks it loads.
function reinisFindActionId($page, $fetch) {
	$re = '/createServerReference\)\("([0-9a-f]{20,})"[^)]{0,200}?"ensureAnonSessionAction"/';
	if (preg_match($re, $page, $m)) {
		return $m[1];
	}
	preg_match_all('#/_next/static/chunks/[A-Za-z0-9_.~-]+\.js#', $page, $chunks);
	foreach (array_unique($chunks[0]) as $chunk) {
		$js = $fetch('https://reinis.nl' . $chunk);
		if (strpos($js, 'ensureAnonSessionAction') !== false && preg_match($re, $js, $m)) {
			return $m[1];
		}
	}
	return '';
}

function getReinisDates($params) {
	$zipcode = strtoupper(str_replace(' ', '', isset($params['zipcode']) ? (string) $params['zipcode'] : ''));
	$nr = isset($params['nr']) ? trim((string) $params['nr']) : '';
	$addition = isset($params['t']) ? trim((string) $params['t']) : '';
	$cookieFile = tempnam(sys_get_temp_dir(), 'dzreinis');
	$request = function ($url, $extra = array()) use ($cookieFile) {
		$res = dashticz_http_request($url, array_merge(array(
			'cookieFile' => $cookieFile,
			'connectTimeout' => 15,
			'timeout' => 30,
			'userAgent' => 'Mozilla/5.0 (Dashticz)',
		), $extra));
		return ($res['failed'] || $res['status'] < 200 || $res['status'] >= 300) ? '' : $res['body'];
	};
	try {
		$actionId = reinisFindActionId($request('https://reinis.nl/postcode'), $request);
		if ($actionId === '') {
			report('Reinis: session action not found', 'info');
			return array();
		}
		$request('https://reinis.nl/postcode', array(
			'post' => true,
			'body' => json_encode(array(array('postcode' => $zipcode, 'huisnummer' => $nr, 'toev' => $addition))),
			'headers' => array('Next-Action: ' . $actionId, 'Accept: text/x-component', 'Content-Type: text/plain;charset=UTF-8'),
		));
		$lookup = json_decode($request('https://reinis.nl/api/proxy/addresses/lookup?' . http_build_query(array(
			'postcode' => $zipcode, 'huisnummer' => $nr, 'toevoeging' => $addition,
		))), true);
		$addressId = isset($lookup['data']['address']['id']) ? (string) $lookup['data']['address']['id'] : '';
		if ($addressId === '') {
			report('Reinis: address not found', 'info');
			return array();
		}
		$subscription = json_decode($request('https://reinis.nl/api/proxy/pickups/ical-subscription?addressId=' . rawurlencode($addressId)), true);
		$icalUrl = isset($subscription['data']['url']) ? (string) $subscription['data']['url'] : '';
		if (!reinisIcalUrlAllowed($icalUrl)) {
			report('Reinis: no calendar link', 'info');
			return array();
		}
		return icalToDates($request($icalUrl));
	} finally {
		@unlink($cookieFile);
	}
}

// The calendar link must point to Reinis or its platform (Scoop), so the
// bridge never fetches another host because of an answer it got.
function reinisIcalUrlAllowed($url) {
	$parts = parse_url((string) $url);
	if (!$parts || strtolower(isset($parts['scheme']) ? $parts['scheme'] : '') !== 'https' || empty($parts['host'])) {
		return false;
	}
	return (bool) preg_match('/(^|\.)(reinis\.nl|scoopresident\.com)$/i', $parts['host']);
}

// Single-day VEVENTs (DTSTART + SUMMARY) of an iCal file, as date => title.
function icalToDates($ical) {
	$allDates = array();
	$ical = preg_replace("/\r?\n[ \t]/", '', (string) $ical);
	if (!preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ical, $events)) {
		return $allDates;
	}
	foreach ($events[1] as $event) {
		if (!preg_match('/^DTSTART[^:\r\n]*:(\d{4})(\d{2})(\d{2})/m', $event, $d)) {
			continue;
		}
		if (!preg_match('/^SUMMARY[^:\r\n]*:(.*)$/m', $event, $s)) {
			continue;
		}
		$date = $d[1] . '-' . $d[2] . '-' . $d[3];
		$title = trim(str_replace(array('\\,', '\\;', '\\n'), array(',', ';', ' '), $s[1]));
		if ($title !== '') {
			$allDates[$date][$title] = $date;
		}
	}
	return $allDates;
}
