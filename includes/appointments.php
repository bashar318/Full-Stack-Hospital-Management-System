<?php

/**
 * Check for a medical record while the caller holds a lock on the appointment row.
 */
function appointment_has_medical_record(mysqli $conn, int $appointmentId): bool
{
    $stmt = mysqli_prepare($conn, 'SELECT RecordID FROM MedicalRecord WHERE AppointmentID = ? LIMIT 1');
    if (!$stmt) {
        json_db_error($conn);
    }

    mysqli_stmt_bind_param($stmt, 'i', $appointmentId);
    if (!mysqli_stmt_execute($stmt)) {
        json_db_error($conn, $stmt);
    }

    $result = mysqli_stmt_get_result($stmt);
    if (!$result) {
        json_db_error($conn, $stmt);
    }
    $record = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    mysqli_stmt_close($stmt);

    return $record !== null;
}
