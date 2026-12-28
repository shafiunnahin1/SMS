<?php

// D123 (R2.1.3): limits of the JSON/TOON question import (operational, so they live in config)
return [
    'max_file_kb' => (int) env('QB_IMPORT_MAX_FILE_KB', 20480),    // 20 MB a file
    'max_files' => (int) env('QB_IMPORT_MAX_FILES', 10),
    'max_records' => (int) env('QB_IMPORT_MAX_RECORDS', 10000),     // a batch
    'max_pdf_kb' => (int) env('QB_IMPORT_MAX_PDF_KB', 51200),    // D124: 50 MB a PDF (qbank's)
    'max_pdf_pages' => (int) env('QB_IMPORT_MAX_PDF_PAGES', 300),
    // D373 (QBZ.1): one ZIP with the pictures. Not above 90 MB: the site is reached through a tunnel that takes about 100 MB a request;
    // infra/nginx.conf and docker/php/uploads.ini allow 100 MB for it
    'max_zip_kb' => (int) env('QB_IMPORT_MAX_ZIP_KB', 92160),
    'max_zip_entries' => (int) env('QB_IMPORT_MAX_ZIP_ENTRIES', 5000),
    'max_unzipped_mb' => (int) env('QB_IMPORT_MAX_UNZIPPED_MB', 300),
    'max_pictures' => (int) env('QB_IMPORT_MAX_PICTURES', 1000),
    'max_picture_kb' => 2048,                                       // as the editor's own upload (QbMediaController::MAX_KB)
    'max_pictures_per_question' => 10,                              // as QbQuestionRequest's media_ids
    'chunk' => (int) env('QB_IMPORT_CHUNK', 500),                   // records a queued chunk parses
];
