<?php

namespace App\Integrations\Evidence;

interface EvidenceSummarizer
{
    /** @param array $papers from PubMedClient::search  @return string answer citing [PMID:n] */
    public function summarize(string $question, array $papers): string;
}
