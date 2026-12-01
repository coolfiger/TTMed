<?php

namespace App\Integrations\Scribe;

/** Errors safe to show the doctor (no secrets, no patient data). */
class ScribeException extends \RuntimeException {}
