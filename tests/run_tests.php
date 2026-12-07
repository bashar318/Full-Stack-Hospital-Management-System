<?php
/**
 * Automated Integration & Security Test Suite for SWER353 Hospital Management System
 * Usage:
 *   CLI:     php tests/run_tests.php http://localhost/Full-Stack-Hospital-Management-System
 *   Browser: http://localhost/Full-Stack-Hospital-Management-System/tests/run_tests.php
 *
 * WARNING: Run ONLY on a local/staging test database! Delete tests/ before production deployment.
 */

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

// Configuration (Update credentials if you changed default seeded passwords)
$baseUrl = $isCli && isset($argv[1])
    ? rtrim($argv[1], '/')
    : ($isCli
        ? 'http://localhost/Full-Stack-Hospital-Management-System'
        : rtrim(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['SCRIPT_NAME'])), '/'));

$accounts = [
    'admin'        => ['username' => 'admin',        'password' => 'Admin1234'],
    'receptionist' => ['username' => 'receptionist', 'password' => 'Recep1234'],
    'doctor1'      => ['username' => 'doctor1',      'password' => 'Doctor1234'],
];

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

$res = $guest->login('admin', 'WrongPass999');
assert_test('1.2', 'Wrong password rejected with HTTP 401', $res['status'] === 401, "Got HTTP {$res['status']}");

// --- SECTION 2 & 8.3: Administrator & CSRF ---
$admin = new ApiClient($baseUrl);
$loginRes = $admin->login($accounts['admin']['username'], $accounts['admin']['password']);
assert_test('1.1', 'Admin login succeeds (HTTP 200)', $loginRes['status'] === 200 && ($loginRes['json']['success'] ?? false) === true, "HTTP {$loginRes['status']} - Update \$accounts in run_tests.php if password was changed");

if ($loginRes['status'] === 200) {
    // 8.3 CSRF check
    $csrfRes = $admin->request('POST', '/api/departments/create.php', ['departmentName' => 'CSRF Test'], false);
    assert_test('8.3', 'POST without X-CSRF-Token header is rejected (HTTP 403)', $csrfRes['status'] === 403, "Got HTTP {$csrfRes['status']}");

    // 2.1 Read all tables
    foreach (['patients', 'appointments', 'records', 'doctors', 'departments', 'users'] as $mod) {
        $r = $admin->request('GET', "/api/{$mod}/list.php");
        assert_test("2.1-{$mod}", "Admin can load {$mod} list", $r['status'] === 200 && ($r['json']['success'] ?? false) === true, "HTTP {$r['status']}");
    }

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