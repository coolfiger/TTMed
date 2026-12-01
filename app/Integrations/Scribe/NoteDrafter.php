<?php

namespace App\Integrations\Scribe;

interface NoteDrafter
{
    /**
     * Draft a SOAP note from a consultation transcript.
     *
     * @param  array  $context  De-identified context: age, sex, chief complaint, vitals.
     * @return array{subjective:string, objective:string, assessment:string, plan:string,
     *               investigations_ordered:string, follow_up_instructions:string, flags:string[]}
     */
    public function draft(string $transcript, array $context): array;

    public function ping(): void;
}
