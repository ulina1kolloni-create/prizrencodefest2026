<?php

declare(strict_types=1);

require_once __DIR__.'/GroqAiService.php';

final class LegalChatAssistant
{
    private readonly GroqAiService $ai;

    public function __construct(private readonly PDO $db, array $config)
    {
        $this->ai = new GroqAiService($config);
    }

    public function classify(string $message, array $history, string $locale): array
    {
        $categories = $this->db->query('SELECT name, description FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        $messages = $this->messages($categories, $history, $message, $locale);
        $content = $this->ai->complete($messages, true, 512, 0.2);
        $response = json_decode($content, true);
        if (! is_array($response)) {
            throw new GroqAiException('invalid_response', 'Groq returned an invalid legal-intake response.');
        }
        $classification = $this->validateClassification($response, $categories, $locale);
        $classification['lawyers'] = $this->matchingLawyers(
            $classification['primary_specialization'],
            $classification['secondary_specializations'],
        );

        return $classification;
    }

    private function messages(array $categories, array $history, string $message, string $locale): array
    {
        $catalog = implode("\n", array_map(
            static fn (array $category): string => '- '.$category['name'].': '.($category['description'] ?: 'No additional description.'),
            $categories,
        ));
        $language = $locale === 'sq' ? 'Albanian' : 'English';
        $system = 'You are a preliminary legal-intake assistant for a Kosovo-focused lawyer directory. '.
            'Respond in '.$language.'. Classify only into the exact database categories below. Never invent categories, provide legal advice, state that a law has been violated, or predict a legal outcome. '.
            'Summarize allegations neutrally as the user described them. Ask at most one short follow-up question when essential and do not request unnecessary sensitive details. '.
        'When the description already clearly matches a category, set follow_up_needed to false and follow_up_question to null even if other details are unknown. Do not ask the user to assess legal validity or merits, and do not ask them to repeat a fact they already stated. '.
            'For immediate danger, arrest, serious threats, or urgent deadlines, recommend urgent professional assistance and do not imply legal outcomes. '.
            'Choose the closest exact category whenever the described issue matches one; missing legal details or jurisdiction alone are not reasons to return null. '.
            'Eviction, rent, landlord, or tenant issues match Property and Real Estate Law; dismissal, wages, or workplace issues match Employment and Labor Law; divorce or custody issues match Family and Divorce Law. '.
            'Return valid JSON only with keys: primary_specialization, secondary_specializations, confidence, reason, summary, follow_up_needed, follow_up_question, urgent_assistance. '.
            'Use null primary_specialization and an empty secondary list when the situation is insufficiently described. confidence must be high, medium, or low; urgent_assistance must be a boolean.'.
            "\nAllowed categories:\n".$catalog;
        $messages = [['role' => 'system', 'content' => $system]];
        foreach (array_slice($history, -10) as $turn) {
            if (isset($turn['role'], $turn['content'])
                && in_array($turn['role'], ['user', 'assistant'], true)
                && is_string($turn['content'])) {
                $messages[] = ['role' => $turn['role'], 'content' => mb_substr($turn['content'], 0, 2000, 'UTF-8')];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        return $messages;
    }

    private function validateClassification(array $response, array $categories, string $locale): array
    {
        $names = array_column($categories, 'name');
        $primary = $this->matchName($response['primary_specialization'] ?? null, $names);
        $secondary = [];
        foreach ((array) ($response['secondary_specializations'] ?? []) as $name) {
            $matched = $this->matchName($name, $names);
            if ($matched !== null && $matched !== $primary && ! in_array($matched, $secondary, true)) {
                $secondary[] = $matched;
            }
        }
        $confidence = strtolower((string) ($response['confidence'] ?? 'low'));
        if (! in_array($confidence, ['high', 'medium', 'low'], true) || $primary === null) {
            $confidence = 'low';
        }

        $summary = $this->limitedText($response['summary'] ?? null, 500);
        $reason = $this->limitedText($response['reason'] ?? null, 500);
        $followUpQuestion = $this->limitedText($response['follow_up_question'] ?? null, 500);
        if ($locale === 'sq') {
            $summary = $primary === null
                ? null
                : 'Përshkrimi juaj lidhet me fushën e specializimit "'.specialtyLabel($primary).'".';
            $reason = $primary === null
                ? null
                : 'Ky rekomandim bazohet në temën kryesore të përshkrimit tuaj.';
            $followUpQuestion = $primary === null
                ? 'A mund të tregoni nëse çështja lidhet me punën, pronën, familjen, kontratat apo një fushë tjetër?'
                : null;
        }

        return [
            'primary_specialization' => $primary,
            'secondary_specializations' => array_slice($secondary, 0, 3),
            'confidence' => $confidence,
            'reason' => $reason,
            'summary' => $summary,
            'follow_up_needed' => $primary === null,
            'follow_up_question' => $primary === null ? $followUpQuestion : null,
            'urgent_assistance' => (bool) ($response['urgent_assistance'] ?? false),
        ];
    }

    private function matchingLawyers(?string $primary, array $secondary): array
    {
        $names = array_values(array_filter(array_unique(array_merge([$primary], $secondary))));
        if ($names === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($names), '?'));
        $query = $this->db->prepare('SELECT l.id, l.name, l.slug, l.photo_url, l.specialization, l.years_experience AS experience, l.city AS location
            FROM lawyers l LEFT JOIN users u ON u.id = l.user_id
            WHERE l.verification_status = ? AND l.verified_at IS NOT NULL AND l.account_status = ?
                AND l.deleted_at IS NULL AND (l.user_id IS NULL OR (u.is_active = 1 AND u.deleted_at IS NULL))
                AND l.specialization IN ('.$placeholders.')
            ORDER BY CASE WHEN l.specialization = ? THEN 0 ELSE 1 END, l.is_featured DESC, l.years_experience DESC
            LIMIT 6');
        $query->execute(array_merge(['approved', 'active'], $names, [$primary]));
        $base = url('/');

        return array_map(static fn (array $lawyer): array => [
            'id' => (int) $lawyer['id'],
            'name' => $lawyer['name'],
            'slug' => $lawyer['slug'],
            'photo_url' => $lawyer['photo_url'],
            'specialization' => $lawyer['specialization'],
            'experience' => (int) $lawyer['experience'],
            'location' => $lawyer['location'],
            'profile_url' => $base.'lawyers/'.$lawyer['slug'],
        ], $query->fetchAll(PDO::FETCH_ASSOC));
    }

    private function matchName(mixed $value, array $names): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        foreach ($names as $name) {
            $valueSlug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');
            $nameSlug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            if (strcasecmp(trim($value), trim($name)) === 0 || $valueSlug === $nameSlug) {
                return $name;
            }
        }

        return null;
    }

    private function limitedText(mixed $value, int $limit): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim(strip_tags($value)), 0, $limit, 'UTF-8');
    }
}
