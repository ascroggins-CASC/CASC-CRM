<?php
declare(strict_types=1);

function e(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function page_url(string $page, string $id = ''): string
{
    return './?' . http_build_query(array_filter(['page' => $page, 'id' => $id], static fn ($v) => $v !== ''));
}

function person_link(array $person, string $id): string
{
    return '<a class="person-link" href="' . e(page_url(str_starts_with($id, 'PR-') ? 'prospect' : 'person', $id)) . '">' . e($person['name']) . '</a>';
}

function badge(string $label): string
{
    $tone = match ($label) {
        'Ready for review', 'Ready to award', 'Checked in', 'Complete' => 'success',
        'Missing documents', 'Needs review', 'Overdue' => 'warn',
        default => 'accent',
    };
    return '<span class="status status-' . $tone . '">' . e($label) . '</span>';
}

function field_choices(array $field): array
{
    $choices = !empty($field['listId']) ? ($field['optionDetails'] ?? []) : array_map(static fn ($option) => ['code' => $option, 'label' => $option, 'description' => ''], $field['options']);
    if (empty($field['listId']) && $field['type'] === 'radio' && !empty($field['branching'])) { return $choices; }
    $terms = ($field['choiceOrder'] ?? '') === 'startOn' || ($field['listId'] ?? '') === 'terms';
    $codeOrder = ($field['choiceOrder'] ?? '') === 'code';
    $countries = ($field['listResource'] ?? '') === 'countries' || strcasecmp($field['listName'] ?? '', 'Countries') === 0;
    $isUnitedStates = static fn(array $choice): bool => in_array(strtoupper(trim($choice['code'])), ['US','USA'], true) || preg_match('/^United States(?: of America)?$/iD', trim($choice['label'])) === 1;
    usort($choices, static function (array $a, array $b) use ($terms, $codeOrder, $countries, $isUnitedStates): int {
        if ($countries) { $priority = (int)$isUnitedStates($b) - (int)$isUnitedStates($a); if ($priority !== 0) { return $priority; } }
        if ($codeOrder && !$countries) { return strnatcasecmp($a['code'], $b['code']); }
        if ($terms) {
            $aDate = $a['startOn'] ?? ''; $bDate = $b['startOn'] ?? '';
            // Undated legacy choices retain their source order after dated terms.
            if ($aDate === '' && $bDate === '') { return 0; }
            $dateOrder = strcmp($aDate ?: '9999-99-99', $bDate ?: '9999-99-99');
            if ($dateOrder !== 0) { return $dateOrder; }
        }
        return strnatcasecmp($a['label'], $b['label']) ?: strcmp($a['code'], $b['code']);
    });
    return $choices;
}

function field_remote_choices(array $field): bool
{
    return ($field['type'] ?? '') === 'select' && !empty($field['listId']) && count($field['options'] ?? []) > 500;
}

function information_icon(string $label, string $description, string $glyph = 'info'): string
{
    if ($description === '') { return ''; }
    return '<details class="info-help"><summary aria-label="Information about ' . e($label) . '">' . icon($glyph) . '</summary><div class="info-help-content"><strong>' . e($label) . '</strong><p>' . e($description) . '</p></div></details>';
}

function field_information(array $field): string
{
    return information_icon($field['label'], $field['listDescription'] ?? '');
}

function choice_description(array $field, string $value): string
{
    if ($value === '') { return ''; }
    foreach (($field['optionDetails'] ?? field_choices($field)) as $choice) { if ($choice['code'] === $value) { return $choice['description']; } }
    return '';
}

function selected_choice_help(array $field, string $value, string $id): string
{
    $description = choice_description($field, $value);
    return '<p id="' . e($id) . '" class="selected-choice-help muted small" role="status" aria-live="polite" aria-atomic="true"' . ($description === '' ? ' hidden' : '') . '>' . e($description) . '</p>';
}

function icon(string $name): string
{
    $paths = [
        'disable' => '<circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/>',
        'enable' => '<circle cx="12" cy="12" r="9"/><path d="m7 12 3 3 7-7"/>',
        'settings' => '<path d="m9 3-.6 2.1-2 .9-2-.5-2 3.5 1.5 1.6v2.3L2.4 15l2 3.5 2-.5 2 .9L9 21h4l.6-2.1 2-.9 2 .5 2-3.5-1.5-1.6v-2.3l1.5-1.6-2-3.5-2 .5-2-.9L13 3z"/><circle cx="11" cy="12" r="3"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18h1a2 2 0 0 0 1.4-3.4 1.5 1.5 0 0 1 1.1-2.6H17a4 4 0 0 0 4-4c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="10" r=".7"/><circle cx="10" cy="6.8" r=".7"/><circle cx="14" cy="6.8" r=".7"/><circle cx="17" cy="10" r=".7"/>',
        'copy' => '<rect x="8" y="8" width="12" height="13" rx="2"/><path d="M16 8V3H3v13h5"/>',
        'archive' => '<path d="M4 8h16v13H4zM3 3h18v5H3zM9 12h6"/>',
        'restore' => '<path d="M4 8h16v13H4zM3 3h18v5H3zM12 18v-7m-3 3 3-3 3 3"/>',
        'trash' => '<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7v.01"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4.1 2c-1.1.8-1.6 1.3-1.6 2.5M12 17v.01"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12M3 6h1M3 12h1M3 18h1"/>',
        'home' => '<path d="m3 10 9-7 9 7M5 9v12h14V9m-10 12v-7h6v7"/>',
        'edit' => '<path d="m16 3 5 5-12 12-6 1 1-6zM13 6l5 5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M3 3l18 18M10.6 5.1A11.3 11.3 0 0 1 12 5c6 0 10 7 10 7a16.7 16.7 0 0 1-3.4 3.9m-2.7 2A10.1 10.1 0 0 1 12 19c-6 0-10-7-10-7a16.7 16.7 0 0 1 4-4.5m3.9 2.4a3 3 0 0 0 4.2 4.2"/>',
        'save' => '<path d="M4 3h13l4 4v14H3V3zM7 3v6h10V3M7 21v-8h10v8"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"/>',
        'moon' => '<path d="M20.9 13.1A9 9 0 0 1 10.9 3.1a9 9 0 1 0 10 10z"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M6 18 18 6"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v2"/>',
        'theme' => '<path d="M12 3s7 7 7 12a7 7 0 0 1-14 0c0-5 7-12 7-12z"/>',
        'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>',
        'signin' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>',
        'migrations' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 4 16 4 16 0V5M4 12c0 4 16 4 16 0"/>',
        'api-config' => '<path d="m8 4-6 8 6 8M16 4l6 8-6 8M14 4l-4 16"/>',
        'work' => '<path d="M9 5H5v15h14V5h-4M9 3h6v4H9zM8 12h8M8 16h5"/>',
        'admissions' => '<path d="M4 3h11l5 5v13H4zM14 3v6h6M8 13h8M8 17h5"/>',
        'applications' => '<path d="M4 3h11l5 5v13H4zM14 3v6h6M8 13h8M8 17h5"/>',
        'scholarships' => '<path d="m3 9 9-5 9 5-9 5zM6 11v6c4 3 8 3 12 0v-6M21 9v8"/>',
        'recruiting' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 11h18M7 15h3M14 15h3"/>',
        'people' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v2"/>',
    ];
    return '<svg class="icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['work']) . '</svg>';
}
