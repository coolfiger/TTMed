<?php

/*
 * Platform-level settings for on-server speech-to-text (whisper.cpp). These are set by the
 * platform operator in .env, never by a centre: a centre can only choose "Local Whisper" when
 * the binary and model below exist on this server.
 */
return [
    'whisper' => [
        'binary'  => env('WHISPER_BIN'),               // e.g. /opt/whisper.cpp/build/bin/whisper-cli
        'model'   => env('WHISPER_MODEL'),             // e.g. /opt/whisper.cpp/models/ggml-small.en.bin
        'ffmpeg'  => env('FFMPEG_BIN', '/usr/bin/ffmpeg'),
        'threads' => (int) env('WHISPER_THREADS', 4),
        'timeout' => (int) env('WHISPER_TIMEOUT', 1800), // seconds per recording
    ],
];
