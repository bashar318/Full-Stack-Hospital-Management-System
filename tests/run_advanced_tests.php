<?php
/**
 * Advanced Business Logic, IDOR, and Edge-Case Verification Suite
 * Browser: http://localhost/Full-Stack-Hospital-Management-System/tests/run_advanced_tests.php
 */

header('Content-Type: text/plain; charset=utf-8');

$baseUrl = rtrim(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');

$accounts = [
    'admin'   => ['username' => 'admin',   'password' => 'Admin1234'], // Update if changed
    'doctor1' => ['username' => 'doctor1', 'password' => 'Doctor1234'],
];

$passed = 0;
$failed = 0;
$total  = 0;

function assert_adv(string $id, string $desc, bool $cond, string $details = ''): void
{
    global $passed, $failed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo "[PASS] {$id}: {$desc}\n";
    } else {
        $failed++;
        echo "[FAIL] {$id}: {$desc}" . ($details !== '' ? " --> {$details}" : '') . "\n";
    }
}

class AdvClient
{
    private string $baseUrl;
    private string $cookieFile;
    public string $csrfToken = '';

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = $baseUrl;
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'hms_adv_');
    }

    public function __destruct()
    {
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function req(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        } elseif ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
        }
        if ($this->csrfToken !== '') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrfToken;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $raw = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'raw' => $raw, 'json' => json_decode($raw, true)];
    }

    public function login(string $u, string $p): array
    {
        $res = $this->req('POST', '/api/auth/login.php', ['username' => $u, 'password' => $p]);
        if ($res['status'] === 200 && isset($res['json']['data']['csrfToken'])) {
            $this->csrfToken = $res['json']['data']['csrfToken'];
        }
        return $res;
    }
}

echo "=================================================================\n";
echo "SWER353 Hospital Management System - Advanced Edge-Case Suite\n";
echo "=================================================================\n\n";

$admin = new AdvClient($baseUrl);
$aLogin = $admin->login($accounts['admin']['username'], $accounts['admin']['password']);
if ($aLogin['status'] !== 200) {
    exit("ERROR: Admin login failed (HTTP {$aLogin['status']}). Update password in script.\n");
}
$adminId = $aLogin['json']['data']['user']['userId'];

// 1. Admin Self-Deactivation Guard
$selfDeactivate = $admin->req('POST', '/api/users/set_active.php', ['id' => $adminId, 'isActive' => false]);
assert_adv('ADV-1', 'Admin cannot deactivate own account (HTTP 409)', $selfDeactivate['status'] === 409, "Got HTTP {$selfDeactivate['status']}");

// 2. Appointment Double-Booking Conflict (409)
$patients = $admin->req('GET', '/api/patients/list.php')['json']['data'] ?? [];
$doctors  = $admin->req('GET', '/api/doctors/list.php')['json']['data'] ?? [];

if (!empty($patients) && !empty($doctors)) {
    $pid = $patients[0]['patientId'];
    $did = $doctors[0]['doctorId'];
    $slot = '2027-06-15 10:30:00';

    $appt1 = $admin->req('POST', '/api/appointments/create.php', [
        'patientId' => $pid, 'doctorId' => $did, 'appointmentDate' => $slot,
        'reason' => 'Adv Test 1', 'status' => 'Scheduled'
    ]);
    $appt1Id = $appt1['json']['data']['appointmentId'] ?? 0;
    assert_adv('ADV-2a', 'First appointment booked successfully (HTTP 201)', $appt1['status'] === 201, "HTTP {$appt1['status']}");

    $appt2 = $admin->req('POST', '/api/appointments/create.php', [
        'patientId' => $pid, 'doctorId' => $did, 'appointmentDate' => $slot,
        'reason' => 'Adv Test Conflict', 'status' => 'Scheduled'
    ]);
    assert_adv('ADV-2b', 'Double-booking same doctor & time blocked (HTTP 409)', $appt2['status'] === 409, "Got HTTP {$appt2['status']}");

    // 3. Medical Record Integrity & Duplicate Check
    if ($appt1Id > 0) {
        $badRec = $admin->req('POST', '/api/records/create.php', [
            'appointmentId' => $appt1Id, 'patientId' => 999999, 'doctorId' => $did,
            'recordDate' => '2027-06-15', 'symptoms' => 'Test', 'diagnosis' => 'Test', 'treatment' => 'Test'
        ]);
        assert_adv('ADV-3a', 'Medical record with mismatched patientId rejected (HTTP 422)', $badRec['status'] === 422, "Got HTTP {$badRec['status']}");

        $rec1 = $admin->req('POST', '/api/records/create.php', [
            'appointmentId' => $appt1Id, 'patientId' => $pid, 'doctorId' => $did,
            'recordDate' => '2027-06-15', 'symptoms' => 'Fever', 'diagnosis' => 'Flu', 'treatment' => 'Rest'
        ]);
        $rec1Id = $rec1['json']['data']['recordId'] ?? 0;
        assert_adv('ADV-3b', 'Medical record created for valid appointment (HTTP 201)', $rec1['status'] === 201, "HTTP {$rec1['status']}");

        $recDup = $admin->req('POST', '/api/records/create.php', [
            'appointmentId' => $appt1Id, 'patientId' => $pid, 'doctorId' => $did,
            'recordDate' => '2027-06-15', 'symptoms' => 'Dup', 'diagnosis' => 'Dup', 'treatment' => 'Dup'
        ]);
        assert_adv('ADV-3c', 'Duplicate medical record for same appointment blocked (HTTP 409)', $recDup['status'] === 409, "Got HTTP {$recDup['status']}");

        // Cleanup test records
        if ($rec1Id > 0) $admin->req('POST', '/api/records/delete.php', ['id' => $rec1Id]);
        $admin->req('POST', '/api/appointments/delete.php', ['id' => $appt1Id]);
    }
}

// 4. MustChangePassword Enforcement (403)
$tempUser = 'adv_temp_' . time();
$createU = $admin->req('POST', '/api/users/create.php', [
    'username' => $tempUser, 'fullName' => 'Temp Enforcement User',
    'role' => 'Receptionist', 'doctorId' => null, 'password' => 'TempPass123'
]);
$tempUserId = $createU['json']['data']['userId'] ?? 0;

if ($tempUserId > 0) {
    $tempClient = new AdvClient($baseUrl);
    $tLogin = $tempClient->login($tempUser, 'TempPass123');
    assert_adv('ADV-4a', 'New user logs in with mustChangePassword=true', ($tLogin['json']['data']['user']['mustChangePassword'] ?? false) === true);

    $blockedCall = $tempClient->req('GET', '/api/patients/list.php');
    assert_adv('ADV-4b', 'User with mustChangePassword=true blocked from APIs (HTTP 403)', $blockedCall['status'] === 403, "Got HTTP {$blockedCall['status']}");

    // Deactivate temp user for cleanliness
    $admin->req('POST', '/api/users/set_active.php', ['id' => $tempUserId, 'isActive' => false]);
}

// 5. Doctor Horizontal Isolation (IDOR)
$docClient = new AdvClient($baseUrl);
if ($docClient->login($accounts['doctor1']['username'], $accounts['doctor1']['password'])['status'] === 200) {
    $allPatients = $admin->req('GET', '/api/patients/list.php')['json']['data'] ?? [];
    $docPatients = $docClient->req('GET', '/api/patients/list.php')['json']['data'] ?? [];
    $docPatientIds = array_column($docPatients, 'patientId');

    $unassignedPid = null;
    foreach ($allPatients as $p) {
        if (!in_array($p['patientId'], $docPatientIds, true)) {
            $unassignedPid = $p['patientId'];
            break;
        }
    }

    if ($unassignedPid !== null) {
        $idorRes = $docClient->req('GET', '/api/patients/get.php?id=' . $unassignedPid);
        assert_adv('ADV-5', 'Doctor blocked from viewing unassigned patient details (HTTP 404)', $idorRes['status'] === 404, "Got HTTP {$idorRes['status']}");
    } else {
        echo "[SKIP] ADV-5: All patients currently have appointments with doctor1.\n";
    }
}

// 6. Direct Config Exposure Check
$guest = new AdvClient($baseUrl);
$cfgRes = $guest->req('GET', '/config/config.php');
assert_adv('ADV-6', 'Direct access to config/config.php exposes no DB credentials', !str_contains($cfgRes['raw'], 'DB_PASS') && !str_contains($cfgRes['raw'], 'DB_USER'));

echo "\n=================================================================\n";
echo "ADVANCED SUMMARY: {$passed}/{$total} Passed, {$failed} Failed\n";
echo "=================================================================\n";