<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/GroqAiService.php';
require_once dirname(__DIR__).'/app/LegalDocumentAnalysisService.php';

function documentAnalysisCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function documentAnalysisPdf(string $text): string
{
    $escaped = strtr($text, ['\\' => '\\\\', '(' => '\(', ')' => '\)']);
    $stream = $text === '' ? '' : 'BT /F1 12 Tf 72 720 Td ('.$escaped.') Tj ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF\n";
}

$documentReport = [
    'document_type' => 'Service agreement',
    'description' => 'An agreement for consulting services.',
    'main_purpose' => 'Sets out the service and payment terms.',
    'summary' => 'The client pays the stated fee.',
    'obligations' => [['text' => 'Pay the stated fee.', 'reference' => 'Page 1']],
    'important_dates' => [],
    'financial_conditions' => [],
    'rights_and_responsibilities' => [],
    'potential_concerns' => [],
    'terminology' => [],
    'lawyer_questions' => ['When is payment due?'],
    'primary_specialization' => 'Contract Law',
    'other_specializations' => ['Contract Law', 'Unlisted specialty'],
    'confidence' => 'high',
    'jurisdiction' => '',
];
$translationCalls = 0;
$analysisInput = '';
$mockService = new GroqAiService(
    ['groq_api_key' => 'unit-test-only-groq-key', 'groq_model' => 'openai/gpt-oss-120b'],
    static function (string $url, array $headers, string $body, int $timeout) use ($documentReport, &$translationCalls, &$analysisInput): array {
        $request = json_decode($body, true);
        $messages = is_array($request) ? ($request['messages'] ?? []) : [];
        $systemText = is_array($messages[0] ?? null) ? ($messages[0]['content'] ?? '') : '';
        $isAnalysisRequest = is_string($systemText)
            && str_starts_with($systemText, 'You are an informational legal document explainer.');
        if ($isAnalysisRequest) {
            $analysisInput = is_array($messages[1] ?? null) ? (string) ($messages[1]['content'] ?? '') : '';

            return [
                'status' => 200,
                'errno' => 0,
                'body' => json_encode([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => json_encode($documentReport, JSON_THROW_ON_ERROR),
                        ],
                        'finish_reason' => 'stop',
                    ]],
                ], JSON_THROW_ON_ERROR),
            ];
        }

        $translationText = is_array($messages[1] ?? null) ? ($messages[1]['content'] ?? null) : null;
        $translationRequest = is_string($translationText) ? json_decode($translationText, true) : null;
        $requestedTexts = is_array($translationRequest) && is_array($translationRequest['texts'] ?? null)
            ? $translationRequest['texts']
            : [];
        $translationCalls++;
        $translations = array_map(
            static fn (array $item): array => ['id' => $item['id'], 'text' => 'Përkthyer: '.$item['id']],
            $requestedTexts,
        );

        return [
            'status' => 200,
            'errno' => 0,
            'body' => json_encode([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode(['translations' => $translations], JSON_THROW_ON_ERROR),
                    ],
                    'finish_reason' => 'stop',
                ]],
            ], JSON_THROW_ON_ERROR),
        ];
    },
);
$service = new LegalDocumentAnalysisService($mockService);
$specializations = [
    ['id' => 4, 'name' => 'Contract Law', 'description' => 'Agreements and contracts.'],
    ['id' => 8, 'name' => 'Civil Disputes', 'description' => 'Civil matters.'],
];
$pdfPath = tempnam(sys_get_temp_dir(), 'counsel-document-test-');
if (! is_string($pdfPath)
    || file_put_contents($pdfPath, documentAnalysisPdf('Synthetic test contract. Parties: Ada Example and Beta Example. Date: 2026-01-15. Payment is due within 30 days.')) === false) {
    throw new RuntimeException('Could not create a synthetic PDF fixture.');
}
try {
    $report = $service->analyze($pdfPath, 'application/pdf', $specializations, 'en');
} finally {
    unlink($pdfPath);
}
documentAnalysisCheck(str_contains($analysisInput, 'Ada Example') && str_contains($analysisInput, '2026-01-15'),
    'Selectable PDF text was not extracted and submitted as text to Groq.');
documentAnalysisCheck($report['primary_specialization'] === ['id' => 4, 'name' => 'Contract Law'],
    'The report did not map its specialization to an existing database row.');
documentAnalysisCheck($report['other_specializations'] === [], 'Unlisted or duplicate specializations were accepted.');
documentAnalysisCheck($report['obligations'][0]['reference'] === 'Page 1', 'A source reference was lost.');
documentAnalysisCheck($report['locale'] === 'en' && is_string($report['generated_at']),
    'The source report metadata was not added.');

$docxPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'counsel-document-test-'.bin2hex(random_bytes(6)).'.docx';
try {
    $archive = new PharData($docxPath);
    $xml = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Synthetic test paragraph describing a payment obligation and a deadline.</w:t></w:r></w:p></w:body></w:document>';
    $archive->addFromString('word/document.xml', $xml);
    unset($archive);
    $docxReport = $service->analyze(
        $docxPath,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        $specializations,
        'en',
    );
    documentAnalysisCheck($docxReport['summary'] === 'The client pays the stated fee.',
        'DOCX text was not submitted for analysis.');
} finally {
    if (is_file($docxPath)) {
        unlink($docxPath);
    }
}

$translated = $service->translateReport($report, 'sq');
documentAnalysisCheck($translated['locale'] === 'sq', 'The translated report locale was not updated.');
documentAnalysisCheck($translated['summary'] === 'Përkthyer: summary', 'The saved summary was not translated.');
documentAnalysisCheck($translated['primary_specialization'] === $report['primary_specialization'],
    'The database specialization name changed during translation.');
documentAnalysisCheck($translated['obligations'][0]['reference'] === 'Page 1',
    'A source reference changed during report translation.');
documentAnalysisCheck($translationCalls === 1, 'A short report was split into unnecessary translation requests.');

$largeTranslationReport = $report;
$largeTranslationReport['description'] = str_repeat('d', 1200);
$largeTranslationReport['main_purpose'] = str_repeat('p', 1500);
$largeTranslationReport['summary'] = str_repeat('s', 3000);
$callsBeforeLargeTranslation = $translationCalls;
$largeTranslated = $service->translateReport($largeTranslationReport, 'sq');
documentAnalysisCheck($translationCalls - $callsBeforeLargeTranslation >= 2,
    'A long report was not divided into bounded translation requests.');
documentAnalysisCheck($largeTranslated['summary'] === 'Përkthyer: summary',
    'The long report summary was not translated after batching.');

$invalidOutputService = new LegalDocumentAnalysisService(new GroqAiService(
    ['groq_api_key' => 'unit-test-only-groq-key', 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => [
        'status' => 200,
        'errno' => 0,
        'body' => json_encode([
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => '{"primary_specialization":"Not in database"}'],
                'finish_reason' => 'stop',
            ]],
        ], JSON_THROW_ON_ERROR),
    ],
));
$invalidPdfPath = tempnam(sys_get_temp_dir(), 'counsel-invalid-document-');
if (! is_string($invalidPdfPath)) {
    throw new RuntimeException('Could not create a synthetic invalid document fixture.');
}
try {
    file_put_contents($invalidPdfPath, documentAnalysisPdf('A valid synthetic PDF whose mock response has an invalid specialization.'));
    $invalidOutputService->analyze($invalidPdfPath, 'application/pdf', $specializations, 'en');
    throw new RuntimeException('An invented specialization was accepted.');
} catch (GroqAiException $exception) {
    documentAnalysisCheck($exception->reason === 'invalid_response', 'An invented specialization raised the wrong error.');
} finally {
    unlink($invalidPdfPath);
}

$blankPdfPath = tempnam(sys_get_temp_dir(), 'counsel-blank-document-');
if (! is_string($blankPdfPath) || file_put_contents($blankPdfPath, documentAnalysisPdf('')) === false) {
    throw new RuntimeException('Could not create a synthetic blank PDF fixture.');
}
try {
    try {
        $service->analyze($blankPdfPath, 'application/pdf', $specializations, 'en');
        throw new RuntimeException('A PDF with no extractable text was sent to Groq.');
    } catch (GroqAiException $exception) {
        documentAnalysisCheck($exception->reason === 'no_extractable_text',
            'A scanned/blank PDF raised the wrong extraction error.');
    }
} finally {
    unlink($blankPdfPath);
}

echo "Legal document analysis mocked tests passed.\n";
