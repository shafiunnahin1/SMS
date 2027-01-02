<?php

// D249: attendance devices (the device keeps the fingerprint; the platform keeps only the device user-ID / card UID)
return [
    'created' => 'Device added. Copy the secret now: it is not shown again.',
    'rotated' => 'New secret made. Copy it now: it is not shown again; the old one no longer works.',
    'disabled' => 'The device was disabled; its punches are refused.',
    'punches_shape' => 'Send "punches" as a list of 1 to :max punches.',
    'person_not_allowed' => 'This person was not found or is not yours to map.',
    'import_headers' => 'The file needs the columns student_id and value (kind is optional).',
    'import_rows' => 'The file needs between 1 and 2000 rows.',
    'import_no_student' => 'No such student (or not one of yours).',
    'import_bad_value' => 'The value is empty or too long, or the kind is not rfid, device_user or qr.',
    'import_repeated' => 'This value appears twice in the file.',
    'import_failed' => 'Nothing was saved: fix the rows listed and upload again.',
    'imported' => ':n cards / IDs saved.',
    'assigned' => 'Card bound; :n punch(es) processed again.',
    'reprocessed' => ':n punch(es) now matched.',
    'silent_title' => 'Attendance device silent',
    'silent_body' => 'The device ":name" has sent nothing for 15 minutes in school hours.',
];
