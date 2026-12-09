<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test suite can only be run from the command line.');
}

/**
 * Automated Integration & Security Test Suite for SWER353 Hospital Management System
 * Usage:
 *   CLI:     php tests/run_tests.php http://localhost/Full-Stack-Hospital-Management-System
 *
 * WARNING: Run ONLY on a local/staging test database! Delete tests/ before production deployment.
 */

require_once __DIR__ . '/../includes/auth.php';

$baseUrl = isset($argv[1])
    ? rtrim($argv[1], '/')
    : 'http://localhost/Full-Stack-Hospital-Management-System';

$passwordVariables = [
    'admin' => 'HMS_TEST_ADMIN_PASSWORD',
    'receptionist' => 'HMS_TEST_RECEPTIONIST_PASSWORD',
    'doctor1' => 'HMS_TEST_DOCTOR_PASSWORD',
];
$accounts = [
    'admin' => ['username' => 'admin'],
    'receptionist' => ['username' => 'receptionist'],
    'doctor1' => ['username' => 'doctor1'],
];
foreach ($passwordVariables as $role => $variable) {
    $password = getenv($variable);
    if ($password === false || $password === '') {
        exit("ERROR: Set the {$variable} environment variable before running the test suite.\n");
    }
    $accounts[$role]['password'] = $password;
}

if (!function_exists('curl_init')) {
    exit("ERROR: PHP cURL extension is required. Enable extension=curl in php.ini.\n");
}

$passed = 0;
$failed = 0;
$total  = 0;

function assert_test(string $id, string $desc, bool $condition, string $details = ''): void
{
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "[PASS] {$id}: {$desc}\n";
    } else {
        $failed++;
        echo "[FAIL] {$id}: {$desc}" . ($details !== '' ? " --> {$details}" : '') . "\n";
    }
}

class ApiClient
{
    private string $baseUrl;
    private string $cookieFile;
    public string $csrfToken = '';

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = $baseUrl;
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'hms_test_cookie_');
    }

    public function __destruct()
    {
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function request(string $method, string $path, ?array $body = null, bool $withCsrf = true): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Accept: application/json'];

        if ($body !== null) {
            $json = json_encode($body);
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        } elseif ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
        }

        if ($withCsrf && $this->csrfToken !== '') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrfToken;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = json_decode((string)$raw, true);
        return [
            'status' => $status,
            'raw'    => (string)$raw,
            'json'   => is_array($decoded) ? $decoded : null,
            'error'  => $err,
        ];
    }

    public function login(string $username, string $password): array
    {
        $res = $this->request('POST', '/api/auth/login.php', [
            'username' => $username,
            'password' => $password,
        ], false);

        if ($res['status'] === 200 && isset($res['json']['data']['csrfToken'])) {
            $this->csrfToken = (string)$res['json']['data']['csrfToken'];
        }
        return $res;
    }

    public function logout(): array
    {
        $res = $this->request('POST', '/api/auth/logout.php', []);
        $this->csrfToken = '';
        return $res;
    }
}

echo "=================================================================\n";
echo "SWER353 Hospital Management System - Automated Verification Suite\n";
echo "Target URL: {$baseUrl}\n";
echo "=================================================================\n\n";

$guest = new ApiClient($baseUrl);

// Exercise the pure session and proxy-address helpers without changing a live session.
$now = 2000000000;
assert_test(
    '1.5a',
    'Session idle timeout expires after 30 minutes',
    session_is_expired(['created_at' => $now - 3600, 'last_activity' => $now - 1800], $now)
);
assert_test(
    '1.5b',
    'Session absolute lifetime expires after eight hours',
    session_is_expired(['created_at' => $now - 28800, 'last_activity' => $now - 1], $now)
);
assert_test(
    '1.5c',
    'A session within both lifetime limits remains valid',
    !session_is_expired(['created_at' => $now - 3600, 'last_activity' => $now - 60], $now)
);

$originalServer = $_SERVER;
$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'HTTPS, http';
$forwardedHttps = is_https_request();
$_SERVER['REMOTE_ADDR'] = '10.0.0.8';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.25, 10.0.0.9';
$privateProxyClientIp = get_client_ip();
$_SERVER['REMOTE_ADDR'] = '8.8.8.8';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1';
$untrustedForwardedIp = get_client_ip();
$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
$reservedForwardedIp = get_client_ip();
$_SERVER = $originalServer;
assert_test('1.5d', 'Forwarded HTTPS protocol is recognized case-insensitively', $forwardedHttps);
assert_test('1.5e', 'Forwarded client IP is used only behind a private/proxy address', $privateProxyClientIp === '198.51.100.25' && $untrustedForwardedIp === '8.8.8.8' && $reservedForwardedIp === '203.0.113.8');

// Front-end and deployment requirements that do not need a database fixture.
$appointmentHtml = file_get_contents(__DIR__ . '/../frontend/appointments/appointments.html');
$recordsHtml = file_get_contents(__DIR__ . '/../frontend/records/records.html');
$recordsJs = file_get_contents(__DIR__ . '/../frontend/records/records.js');
$authNavJs = file_get_contents(__DIR__ . '/../frontend/shared/auth-nav.js');
$uiJs = file_get_contents(__DIR__ . '/../frontend/shared/ui.js');
$crudHelpersJs = file_get_contents(__DIR__ . '/../frontend/shared/crud-helpers.js');
$loginHtml = file_get_contents(__DIR__ . '/../frontend/auth/login.html');
$publicDoctorsJs = file_get_contents(__DIR__ . '/../frontend/public/our-doctors.js');
$htaccess = file_get_contents(__DIR__ . '/../.htaccess');
$gitignore = file_get_contents(__DIR__ . '/../.gitignore');
assert_test(
    'UX-1',
    'Appointment and record forms use searchable selectors and read-only derived record names',
    is_string($appointmentHtml) && str_contains($appointmentHtml, 'appt-patient-search')
        && str_contains($appointmentHtml, 'appt-doctor-search')
        && is_string($recordsHtml) && str_contains($recordsHtml, 'rec-appt-search')
        && str_contains($recordsHtml, 'name="patientName" type="text" readonly')
    && str_contains($recordsHtml, 'name="doctorName" type="text" readonly')
    && is_string($recordsJs) && str_contains($recordsJs, 'onSelect: (appointment) =>')
    && str_contains($recordsJs, 'form.patientName.value = appointment?.patientName')
    && is_string($crudHelpersJs) && str_contains($crudHelpersJs, 'onSelect?.(selected)')
);
assert_test(
    'UX-2',
    'Shared shell adds skip navigation and dialogs implement focus management',
    is_string($authNavJs) && str_contains($authNavJs, 'Skip to main content')
        && is_string($uiJs) && str_contains($uiJs, "event.key === 'Escape'")
        && str_contains($uiJs, 'activeIsInside')
);
assert_test(
    'UX-3',
    'Tables have server-backed pagination/sorting and toast announcements; public directory remains linked and filterable',
    is_string($crudHelpersJs) && str_contains($crudHelpersJs, 'Previous')
        && str_contains($crudHelpersJs, 'aria-sort')
        && str_contains($uiJs, "el.setAttribute('aria-live', 'polite')")
        && is_string($loginHtml) && str_contains($loginHtml, '../public/our-doctors.html')
        && is_string($publicDoctorsJs) && str_contains($publicDoctorsJs, 'filterDoctors')
);
assert_test(
    'CFG-1',
    'Header directives are guarded and tests are not ignored',
    is_string($htaccess) && str_contains($htaccess, '<IfModule mod_headers.c>')
        && is_string($gitignore) && !str_contains($gitignore, "tests/")
        && !str_contains($gitignore, '.htaccess/')
        && !str_contains($gitignore, '.gitignore/')
);

// --- SECTION 7 & 8: Public Endpoints & Unauthenticated Security ---
$res = $guest->request('GET', '/api/public/doctors.php', null, false);
$noSensitiveFields = true;
if (is_array($res['json']['data'] ?? null)) {
    foreach ($res['json']['data'] as $doc) {
        if (array_key_exists('phone', $doc) || array_key_exists('email', $doc)) {
            $noSensitiveFields = false;
            break;
        }
    }
}
assert_test('7.3', 'Public doctors endpoint returns 200 without phone/email', $res['status'] === 200 && $noSensitiveFields, "HTTP {$res['status']}");

$res = $guest->request('POST', '/api/public/doctors.php', [], false);
assert_test('7.4', 'POST to public endpoint returns HTTP 405', $res['status'] === 405, "Got HTTP {$res['status']}");

$res = $guest->request('GET', '/api/patients/list.php', null, false);
assert_test('8.1', 'Unauthenticated request to protected endpoint returns HTTP 401', $res['status'] === 401, "Got HTTP {$res['status']}");

$res = $guest->request('GET', '/api/users/list.php', null, false);
assert_test('8.1b', 'Unauthenticated request to users endpoint returns HTTP 401', $res['status'] === 401, "Got HTTP {$res['status']}");

// --- SECTION 1: Authentication Validation ---
$res = $guest->login('', '');
assert_test('1.3', 'Empty credentials rejected (401 or 422)', in_array($res['status'], [401, 422], true), "Got HTTP {$res['status']}");

$invalidPassword = bin2hex(random_bytes(16));
$res = $guest->login('admin', $invalidPassword);
assert_test('1.2', 'Wrong password rejected with HTTP 401', $res['status'] === 401, "Got HTTP {$res['status']}");

$throttleUser = 'throttle_' . bin2hex(random_bytes(6));
$throttleStatuses = [];
for ($attempt = 0; $attempt < 5; $attempt++) {
    $throttleStatuses[] = $guest->login($throttleUser, $invalidPassword)['status'];
}
$locked = $guest->login($throttleUser, $invalidPassword);
assert_test(
    '1.4',
    'Five database-backed login failures lock this username/IP pair for subsequent attempts',
    count(array_filter($throttleStatuses, static function ($status): bool { return $status === 401; })) === 5
        && $locked['status'] === 429,
    'Failure statuses: ' . implode(',', $throttleStatuses) . '; lock status: ' . $locked['status']
);

// --- SECTION 2 & 8.3: Administrator & CSRF ---
$admin = new ApiClient($baseUrl);
$loginRes = $admin->login($accounts['admin']['username'], $accounts['admin']['password']);
assert_test('1.1', 'Admin login succeeds (HTTP 200)', $loginRes['status'] === 200 && ($loginRes['json']['success'] ?? false) === true, "HTTP {$loginRes['status']}");

if ($loginRes['status'] === 200) {
    // 8.3 CSRF check
    $csrfRes = $admin->request('POST', '/api/departments/create.php', ['departmentName' => 'CSRF Test'], false);
    assert_test('8.3', 'POST without X-CSRF-Token header is rejected (HTTP 403)', $csrfRes['status'] === 403, "Got HTTP {$csrfRes['status']}");

    // 2.1 Read all tables
    foreach (['patients', 'appointments', 'records', 'doctors', 'departments', 'users'] as $mod) {
        $r = $admin->request('GET', "/api/{$mod}/list.php");
        assert_test("2.1-{$mod}", "Admin can load {$mod} list", $r['status'] === 200 && ($r['json']['success'] ?? false) === true, "HTTP {$r['status']}");
    }

    $patientsForAppointment = $admin->request('GET', '/api/patients/list.php')['json']['data'] ?? [];
    $doctorsForAppointment = $admin->request('GET', '/api/doctors/list.php')['json']['data'] ?? [];
    if (!empty($patientsForAppointment) && !empty($doctorsForAppointment)) {
        $testPatientId = (int) $patientsForAppointment[0]['patientId'];
        $testDoctorId = (int) $doctorsForAppointment[0]['doctorId'];
        $testAppointmentDate = date('Y-m-d', strtotime('+10 years')) . ' 10:00:00';
        $testAppointment = $admin->request('POST', '/api/appointments/create.php', [
            'patientId' => $testPatientId,
            'doctorId' => $testDoctorId,
            'appointmentDate' => $testAppointmentDate,
            'reason' => 'Session and record integrity test',
            'status' => 'Scheduled',
        ]);
        $testAppointmentId = (int) ($testAppointment['json']['data']['appointmentId'] ?? 0);

        if ($testAppointmentId > 0) {
            $completeTestAppointment = $admin->request('POST', '/api/appointments/set_status.php', [
                'id' => $testAppointmentId,
                'status' => 'Completed',
            ]);
            $testRecord = $admin->request('POST', '/api/records/create.php', [
                'appointmentId' => $testAppointmentId,
                'recordDate' => date('Y-m-d'),
                'symptoms' => 'Automated integrity test',
                'diagnosis' => 'Test record',
                'treatment' => 'No treatment',
            ]);
            $testRecordId = (int) ($testRecord['json']['data']['recordId'] ?? 0);

            assert_test(
                '2.8a',
                'Test appointment can be completed and receive a medical record',
                $completeTestAppointment['status'] === 200 && $testRecord['status'] === 201,
                'Completion HTTP ' . $completeTestAppointment['status'] . '; record HTTP ' . $testRecord['status']
            );

            if ($testRecordId > 0) {
                $cancelStatus = $admin->request('POST', '/api/appointments/set_status.php', [
                    'id' => $testAppointmentId,
                    'status' => 'Cancelled',
                ]);
                assert_test(
                    '2.8b',
                    'A completed appointment with a medical record cannot be cancelled',
                    $cancelStatus['status'] === 409
                        && ($cancelStatus['json']['message'] ?? '') === 'This appointment already has a medical record and must stay Completed.',
                    'HTTP ' . $cancelStatus['status']
                );

                $cancelUpdate = $admin->request('POST', '/api/appointments/update.php', [
                    'id' => $testAppointmentId,
                    'patientId' => $testPatientId,
                    'doctorId' => $testDoctorId,
                    'appointmentDate' => $testAppointmentDate,
                    'reason' => 'Attempted status change',
                    'status' => 'Scheduled',
                ]);
                assert_test(
                    '2.8c',
                    'Appointment update cannot move a recorded appointment out of Completed',
                    $cancelUpdate['status'] === 409
                        && ($cancelUpdate['json']['message'] ?? '') === 'This appointment already has a medical record and must stay Completed.',
                    'HTTP ' . $cancelUpdate['status']
                );

                $deleteAppointment = $admin->request('POST', '/api/appointments/delete.php', [
                    'id' => $testAppointmentId,
                ]);
                assert_test(
                    '2.8d',
                    'Appointment with a medical record cannot be deleted',
                    $deleteAppointment['status'] === 409
                        && str_contains((string) ($deleteAppointment['json']['message'] ?? ''), 'medical record'),
                    'HTTP ' . $deleteAppointment['status']
                );

                $admin->request('POST', '/api/records/delete.php', ['id' => $testRecordId]);
            }

            $admin->request('POST', '/api/appointments/delete.php', ['id' => $testAppointmentId]);
        }
    } else {
        assert_test('2.8a', 'Appointment integrity fixtures are available', false, 'No patient or doctor rows found');
    }

    $pagedLists = [
        'patients' => 'id',
        'appointments' => 'date',
        'records' => 'date',
        'doctors' => 'id',
        'departments' => 'name',
        'users' => 'id',
    ];
    foreach ($pagedLists as $module => $sort) {
        $pageRes = $admin->request(
            'GET',
            "/api/{$module}/list.php?page=1&pageSize=2&sort={$sort}&direction=desc"
        );
        $pageRows = $pageRes['json']['data'] ?? null;
        $pageMeta = $pageRes['json']['meta'] ?? [];
        assert_test(
            "2.1-page-{$module}",
            "Admin can sort and page {$module} with a two-row page",
            $pageRes['status'] === 200 && is_array($pageRows) && count($pageRows) <= 2
                && (int) ($pageMeta['pageSize'] ?? 0) === 2
                && array_key_exists('total', $pageMeta),
            "HTTP {$pageRes['status']}"
        );
    }

    $badSort = $admin->request('GET', '/api/patients/list.php?page=1&pageSize=2&sort=PatientID%20DESC');
    assert_test('2.1-sort-validation', 'Unknown sort expressions are rejected (HTTP 422)', $badSort['status'] === 422, "HTTP {$badSort['status']}");
    $badPageSize = $admin->request('GET', '/api/appointments/list.php?page=1&pageSize=101');
    assert_test('2.1-page-size-validation', 'Page sizes over 100 are rejected (HTTP 422)', $badPageSize['status'] === 422, "HTTP {$badPageSize['status']}");

    // 2.2 Department CRUD
    $deptCreate = $admin->request('POST', '/api/departments/create.php', [
        'departmentName' => 'AutoTest Dept ' . time(),
        'location'       => 'Floor 9',
        'phone'          => '02-274-9999',
    ]);
    $deptId = $deptCreate['json']['data']['departmentId'] ?? 0;
    assert_test('2.2a', 'Admin creates department (HTTP 201)', $deptCreate['status'] === 201 && $deptId > 0, "HTTP {$deptCreate['status']}");

    if ($deptId > 0) {
        $deptUpdate = $admin->request('POST', '/api/departments/update.php', [
            'id'             => $deptId,
            'departmentName' => 'AutoTest Dept Updated ' . time(),
            'location'       => 'Floor 10',
            'phone'          => '02-274-8888',
        ]);
        assert_test('2.2b', 'Admin updates department (HTTP 200)', $deptUpdate['status'] === 200, "HTTP {$deptUpdate['status']}");

        $deptDel = $admin->request('POST', '/api/departments/delete.php', ['id' => $deptId]);
        assert_test('2.2c', 'Admin deletes empty department (HTTP 200)', $deptDel['status'] === 200, "HTTP {$deptDel['status']}");
    }

    // 2.7 Foreign key restriction on Department with Doctors
    $docs = $admin->request('GET', '/api/doctors/list.php')['json']['data'] ?? [];
    if (!empty($docs)) {
        $usedDeptId = $docs[0]['departmentId'];
        $fkRes = $admin->request('POST', '/api/departments/delete.php', ['id' => $usedDeptId]);
        assert_test('2.7', 'Deleting department with doctors blocked (HTTP 409)', $fkRes['status'] === 409, "Got HTTP {$fkRes['status']}");
    }

    // 6.2 & 6.3 Validation tests
    $badEmail = $admin->request('POST', '/api/patients/create.php', [
        'firstName'   => 'Test',
        'lastName'    => 'User',
        'dateOfBirth' => '1990-01-01',
        'gender'      => 'Male',
        'phone'       => 'invalid-phone',
        'email'       => 'not-an-email',
        'address'     => 'Test',
        'bloodType'   => 'O+',
    ]);
    assert_test('6.2', 'Invalid email/phone rejected (HTTP 422)', $badEmail['status'] === 422, "Got HTTP {$badEmail['status']}");

    $futureDob = $admin->request('POST', '/api/patients/create.php', [
        'firstName'   => 'Future',
        'lastName'    => 'Baby',
        'dateOfBirth' => '2099-01-01',
        'gender'      => 'Female',
        'phone'       => '059-111-2222',
        'email'       => 'future@example.test',
        'address'     => 'Test',
        'bloodType'   => 'A+',
    ]);
    assert_test('6.3', 'Future date of birth rejected (HTTP 422)', $futureDob['status'] === 422, "Got HTTP {$futureDob['status']}");
}

// --- SECTION 3: Receptionist RBAC ---
$recep = new ApiClient($baseUrl);
$rLogin = $recep->login($accounts['receptionist']['username'], $accounts['receptionist']['password']);
assert_test('3.0', 'Receptionist login succeeds (HTTP 200)', $rLogin['status'] === 200, "HTTP {$rLogin['status']}");

if ($rLogin['status'] === 200) {
    $rDocs = $recep->request('GET', '/api/doctors/list.php');
    assert_test('3.1', 'Receptionist can view doctors (HTTP 200)', $rDocs['status'] === 200, "HTTP {$rDocs['status']}");

    $rRecs = $recep->request('GET', '/api/records/list.php');
    assert_test('3.5', 'Receptionist blocked from Medical Records (HTTP 403)', $rRecs['status'] === 403, "Got HTTP {$rRecs['status']}");

    $rUsers = $recep->request('GET', '/api/users/list.php');
    assert_test('3.6 & 8.2', 'Receptionist blocked from Users API (HTTP 403)', $rUsers['status'] === 403, "Got HTTP {$rUsers['status']}");

    $rAddDept = $recep->request('POST', '/api/departments/create.php', ['departmentName' => 'Unauthorized Dept']);
    assert_test('3.7', 'Receptionist blocked from creating department (HTTP 403)', $rAddDept['status'] === 403, "Got HTTP {$rAddDept['status']}");

    $rDelPat = $recep->request('POST', '/api/patients/delete.php', ['id' => 1]);
    assert_test('3.4', 'Receptionist blocked from deleting patient (HTTP 403)', $rDelPat['status'] === 403, "Got HTTP {$rDelPat['status']}");
}

// --- SECTION 4: Doctor RBAC ---
$doc = new ApiClient($baseUrl);
$dLogin = $doc->login($accounts['doctor1']['username'], $accounts['doctor1']['password']);
assert_test('4.0', 'Doctor login succeeds (HTTP 200)', $dLogin['status'] === 200, "HTTP {$dLogin['status']}");

if ($dLogin['status'] === 200) {
    $dAppts = $doc->request('GET', '/api/appointments/list.php');
    assert_test('4.1', 'Doctor can view own appointments (HTTP 200)', $dAppts['status'] === 200, "HTTP {$dAppts['status']}");

    $dCreateAppt = $doc->request('POST', '/api/appointments/create.php', [
        'patientId'       => 1,
        'doctorId'        => 1,
        'appointmentDate' => '2026-12-20 10:00:00',
        'reason'          => 'Test',
        'status'          => 'Scheduled',
    ]);
    assert_test('4.6', 'Doctor blocked from creating appointment (HTTP 403)', $dCreateAppt['status'] === 403, "Got HTTP {$dCreateAppt['status']}");

    $dUsers = $doc->request('GET', '/api/users/list.php');
    assert_test('4.7', 'Doctor blocked from Users API (HTTP 403)', $dUsers['status'] === 403, "Got HTTP {$dUsers['status']}");
}

// --- SECTION 8.4 & 9.3: Deployment Hygiene ---
$configInWebRoot = file_exists(__DIR__ . '/../config/config.php');
$seedToolExists  = file_exists(__DIR__ . '/../tools/seed_passwords.php');
assert_test('8.4', 'config/config.php exists locally for XAMPP', $configInWebRoot, 'Missing config/config.php');
echo "[INFO] 9.3: tools/seed_passwords.php exists = " . ($seedToolExists ? 'YES (Delete on InfinityFree!)' : 'NO (Clean)') . "\n";

echo "\n=================================================================\n";
echo "SUMMARY: {$passed}/{$total} Passed, {$failed} Failed\n";
echo "=================================================================\n";