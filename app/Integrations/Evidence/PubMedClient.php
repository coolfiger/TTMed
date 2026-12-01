<?php

namespace App\Integrations\Evidence;

use Illuminate\Support\Facades\Http;

/**
 * NCBI E-utilities (free). Only the clinical question is sent; no patient identifiers, and no
 * contact e-mail (the optional NCBI API key just raises the rate limit from 3 to 10 per second).
 */
class PubMedClient
{
    public const BASE = 'https://eutils.ncbi.nlm.nih.gov/entrez/eutils';

    /** High-quality publication types tried first. */
    private const QUALITY = '(systematic review[pt] OR meta-analysis[pt] OR practice guideline[pt] OR guideline[pt] OR randomized controlled trial[pt])';

    public function __construct(private ?string $apiKey = null) {}

    private function params(array $p): array
    {
        return $p + array_filter(['tool' => 'ttmed', 'api_key' => $this->apiKey]);
    }

    /** @return array<int, array{pmid:string,title:string,journal:string,year:string,types:string[],abstract:string,url:string}> */
    public function search(string $question, int $max = 6, int $years = 10): array
    {
        $since = now()->subYears($years)->format('Y/m/d');
        $base = '(' . $question . ') AND ("' . $since . '"[dp] : "3000"[dp]) AND english[la] AND humans[mh]';

        $ids = $this->ids($base . ' AND ' . self::QUALITY, $max);
        if (count($ids) < $max) {
            $ids = array_values(array_unique(array_merge($ids, $this->ids($base, $max))));
        }
        if (!$ids) {
            // Last try without the human/language/date filters.
            $ids = $this->ids($question, $max);
        }
        return $ids ? $this->fetch(array_slice($ids, 0, $max)) : [];
    }

    private function ids(string $term, int $max): array
    {
        $r = Http::timeout(20)->retry(2, 800, throw: false)->get(self::BASE . '/esearch.fcgi', $this->params([
            'db' => 'pubmed', 'term' => $term, 'retmax' => $max, 'sort' => 'relevance', 'retmode' => 'json',
        ]));
        if (!$r->successful()) throw new EvidenceException('PubMed search failed (HTTP ' . $r->status() . ').');
        return array_values(array_map('strval', $r->json('esearchresult.idlist') ?? []));
    }

    private function fetch(array $ids): array
    {
        $r = Http::timeout(30)->retry(2, 800, throw: false)->get(self::BASE . '/efetch.fcgi', $this->params([
            'db' => 'pubmed', 'id' => implode(',', $ids), 'retmode' => 'xml', 'rettype' => 'abstract',
        ]));
        if (!$r->successful()) throw new EvidenceException('Could not fetch PubMed abstracts (HTTP ' . $r->status() . ').');

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($r->body(), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);
        if (!$xml) throw new EvidenceException('PubMed returned an unreadable response.');

        $out = [];
        foreach ($xml->PubmedArticle as $a) {
            $cit = $a->MedlineCitation;
            $art = $cit->Article;
            $pmid = (string) $cit->PMID;
            $abstract = [];
            foreach ($art->Abstract->AbstractText ?? [] as $t) {
                $label = (string) ($t['Label'] ?? '');
                $abstract[] = ($label ? $label . ': ' : '') . trim(strip_tags($t->asXML()));
            }
            $types = [];
            foreach ($art->PublicationTypeList->PublicationType ?? [] as $pt) $types[] = (string) $pt;
            $year = (string) ($art->Journal->JournalIssue->PubDate->Year ?? '') ?: substr((string) ($art->Journal->JournalIssue->PubDate->MedlineDate ?? ''), 0, 4);

            $out[$pmid] = [
                'pmid'     => $pmid,
                'title'    => trim(strip_tags((string) $art->ArticleTitle->asXML())),
                'journal'  => (string) ($art->Journal->ISOAbbreviation ?: $art->Journal->Title),
                'year'     => $year,
                'types'    => array_values(array_intersect($types, ['Systematic Review', 'Meta-Analysis', 'Practice Guideline', 'Guideline', 'Randomized Controlled Trial', 'Review'])),
                'abstract' => mb_substr(implode("\n", $abstract), 0, 4000),
                'url'      => 'https://pubmed.ncbi.nlm.nih.gov/' . $pmid . '/',
            ];
        }
        // Keep relevance order from esearch.
        return array_values(array_filter(array_map(fn ($id) => $out[$id] ?? null, $ids)));
    }
}
