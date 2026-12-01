<?php

return [

    /*
    | Seconds after the timer ends in which the final auto-submit is still accepted (network delay only).
    */
    'grace_seconds' => 5,

    /*
    | Losing the internet cancels a running exam. The exam page checks in every `heartbeat_seconds` and warns
    | the student after `connection_warning_seconds` without a reply. After `connection_timeout_seconds` of
    | silence the exam is cancelled. A device that reports it is offline is cancelled after
    | `offline_grace_seconds`.
    */
    'heartbeat_seconds' => 2,
    'connection_warning_seconds' => 4,
    'connection_timeout_seconds' => 10,
    'offline_grace_seconds' => 1,

    /*
    | Our own downtime never cancels anyone. A gap longer than `outage_after_seconds` in the server's pulse
    | counts as downtime, and running exams get that time back. The scheduler checks `health_url`.
    */
    'outage_after_seconds' => 5,
    'health_url' => env('QUIZORA_HEALTH_URL', rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/').'/up'),

    /*
    | How long a student has to start the new exam a teacher allows after a connection problem.
    */
    'retake_window_hours' => 24,

    /*
    | The teachers' AI question helper. The "sample" driver writes marked placeholder questions and needs no key.
    | A real service gets its own driver in AppServiceProvider; its key goes in .env, never in this file.
    */
    'ai' => [
        'driver' => env('QUIZORA_AI_DRIVER', 'sample'),
        // A second key is tried when the first is out of quota. Gemini counts quota per Google Cloud project,
        // so it only helps when the keys come from different projects.
        'keys' => [env('QUIZORA_AI_KEY'), env('QUIZORA_AI_KEY_2')],
        'model' => env('QUIZORA_AI_MODEL'),
        // Groq: the backup when Gemini cannot answer, or the only service with QUIZORA_AI_DRIVER=groq.
        'groq_key' => env('QUIZORA_GROQ_KEY'),
        'groq_model' => env('QUIZORA_GROQ_MODEL'),
        'max_questions' => 20,
        'max_pending' => 60,
        'max_upload_kb' => 20 * 1024,
        'max_material_chars' => 60000,
    ],

];
