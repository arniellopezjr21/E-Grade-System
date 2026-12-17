<?php
/** Shared na bahagi ng SF5A at SF5B (Senior High School lang). */
declare(strict_types=1);

/** Section para sa SF5A/SF5B: kailangang Grade 11 o 12. */
function require_shs_section(string $form): array
{
    $section = require_section_for_form($form, (int)($_GET['section'] ?? 0));
    if (!is_shs($section['grade_level'])) {
        abort(404, 'Para lang sa Senior High School (Grade 11 at 12) ang form na ito.');
    }
    return $section;
}

/** Complete = may Final Grade at pasado sa lahat ng naka-link na subject. */
function shs_is_complete(array $studentGrades): bool
{
    return $studentGrades['action'] === 'promoted';
}

/** Mga back subject: bagsak, at mga wala pang Final Grade. */
function shs_back_subjects(array $studentGrades): string
{
    return implode(', ', array_merge($studentGrades['failed'], array_map(fn($a) => $a . ' (incomplete)', $studentGrades['incomplete'])));
}
