<?php
// IWQM - BYETHOST / ONLINE HOSTING CONFIGURATION
// Upload the CONTENTS of this htdocs folder to your ByetHost htdocs directory.

// =====================================================
// BYETHOST MYSQL DATABASE
// =====================================================

define('DB_HOST', 'sql309.byethost7.com');
define('DB_NAME', 'b7_41145470_iwqm_db');
define('DB_USER', 'b7_41145470');
define('DB_PASS', 'dbwhb!@^');

define('DB_PORT', 3306);


// =====================================================
// APPLICATION SETTINGS
// =====================================================

define(
    'APP_NAME',
    'NIA Irrigation Water Quality Monitoring System'
);

define('APP_TIMEZONE', 'Asia/Manila');


// =====================================================
// BYETHOST WEBSITE URL
// =====================================================

// This is still the public website/dashboard.
// ESP32 sensor readings will NOT be sent here anymore.
define(
    'APP_PUBLIC_URL',
    'https://capstone.byethost7.com'
);


// =====================================================
// CLOUDFLARE WORKER SENSOR API
// =====================================================

// ESP32 -> Cloudflare Worker -> Cloudflare D1
//
// IMPORTANT:
// Do not add a trailing slash.
//
// Worker:
// https://iwqm-receiver.nia-iwqm.workers.dev
//
// Receive endpoint:
// https://iwqm-receiver.nia-iwqm.workers.dev/api/receive
//
// Ping endpoint:
// https://iwqm-receiver.nia-iwqm.workers.dev/api/ping

define(
    'SENSOR_API_BASE_URL',
    'https://iwqm-receiver.nia-iwqm.workers.dev'
);


// =====================================================
// ESP32 STATION API KEYS
// =====================================================

define(
    'IOT_API_KEY',
    'IWQM_STN-001'
);

const IOT_STATION_API_KEYS = [

    'ST-001' => 'IWQM_STN-001',

    'ST-002' => 'IWQM_STN-002',

];


// =====================================================
// APPLICATION BASE PATH AUTO-DETECTION
// =====================================================

// This allows the system to work whether it is uploaded
// directly inside:
//
// htdocs/
//
// or inside a subfolder such as:
//
// htdocs/IWQM/

$projectRoot = realpath(dirname(__DIR__));

$documentRoot =
    isset($_SERVER['DOCUMENT_ROOT'])
        ? realpath($_SERVER['DOCUMENT_ROOT'])
        : false;

$detectedBasePath = '';

if ($projectRoot && $documentRoot) {

    $projectRootNormalized =
        str_replace(
            '\\',
            '/',
            $projectRoot
        );

    $documentRootNormalized =
        rtrim(
            str_replace(
                '\\',
                '/',
                $documentRoot
            ),
            '/'
        );

    if (
        stripos(
            $projectRootNormalized,
            $documentRootNormalized
        ) === 0
    ) {

        $detectedBasePath =
            substr(
                $projectRootNormalized,
                strlen($documentRootNormalized)
            );

        $detectedBasePath =
            '/' . trim(
                (string) $detectedBasePath,
                '/'
            );

        if ($detectedBasePath === '/') {

            $detectedBasePath = '';

        }
    }
}

define(
    'APP_BASE_PATH',
    $detectedBasePath
);


// =====================================================
// TIMEZONE
// =====================================================

date_default_timezone_set(
    APP_TIMEZONE
);