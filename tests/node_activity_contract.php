<?php
declare(strict_types=1);

$GLOBALS['jvb_activity_filter_calls'] = 0;
$GLOBALS['jvb_activity_shortcode_calls'] = 0;

function add_action(string $name, callable $callback, int $priority = 10, int $acceptedArgs = 1): void {}
function add_filter(string $name, callable $callback, int $priority = 10, int $acceptedArgs = 1): void {}
function apply_filters(string $name, mixed $value, mixed ...$args): mixed {
    if ($name === 'jvb_render_element') $GLOBALS['jvb_activity_filter_calls']++;
    return $value;
}
function widget_expand_shortcodes(string $html, PDO $pdo): string {
    $GLOBALS['jvb_activity_shortcode_calls']++;
    return str_replace('[probe]', 'SHORTCODE-RAN', $html);
}

require_once dirname(__DIR__) . '/plugin.php';

$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $message . PHP_EOL;
    if (!$ok) $failures[] = $message;
};

$legacy = jvb_normalize_layout([
    'sections' => [[
        'id' => 'legacy-section',
        'rows' => [[
            'id' => 'legacy-row',
            'cols' => [[
                'id' => 'legacy-col',
                'elements' => [['id' => 'legacy-element', 'type' => 'heading']],
            ]],
        ]],
    ]],
]);
$legacyNodes = [
    $legacy['sections'][0],
    $legacy['sections'][0]['rows'][0],
    $legacy['sections'][0]['rows'][0]['cols'][0],
    $legacy['sections'][0]['rows'][0]['cols'][0]['elements'][0],
];
$check(array_reduce($legacyNodes, static fn(bool $ok, array $node): bool => $ok && ($node['active'] ?? null) === true, true),
    'legacy nodes without activity metadata normalize to active');

$malformed = ['sections' => [['id' => 'bad-section', 'active' => 'false', 'rows' => []]]];
$check(!jvb_layout_activity_is_valid($malformed), 'non-boolean activity metadata is rejected');
$check(jvb_normalize_layout($malformed)['sections'][0]['active'] === false, 'malformed stored activity fails closed');
$check(jvb_layout_activity_is_valid(['sections' => [['id' => 'valid-section', 'active' => false, 'rows' => []]]]),
    'boolean activity metadata is accepted');

$layout = jvb_normalize_layout([
    'settings' => ['custom_css' => ''],
    'sections' => [
        [
            'id' => 'active-section',
            'settings' => ['custom_css' => 'outline-color:green'],
            'rows' => [
                [
                    'id' => 'active-row',
                    'settings' => [],
                    'cols' => [[
                        'id' => 'active-col',
                        'settings' => [],
                        'elements' => [
                            ['id' => 'active-element', 'type' => 'heading', 'settings' => ['text' => 'Visible heading', 'custom_css' => 'color:green']],
                            ['id' => 'inactive-element', 'active' => false, 'type' => 'richtext', 'settings' => ['content' => '[probe] hidden element', 'custom_css' => 'color:red']],
                        ],
                    ]],
                ],
                [
                    'id' => 'inactive-row',
                    'active' => false,
                    'settings' => ['custom_css' => 'color:orange'],
                    'cols' => [[
                        'id' => 'row-child-col',
                        'elements' => [['id' => 'row-child-element', 'type' => 'richtext', 'settings' => ['content' => '[probe] hidden row']]],
                    ]],
                ],
                [
                    'id' => 'col-parent-row',
                    'cols' => [[
                        'id' => 'inactive-col',
                        'active' => false,
                        'elements' => [['id' => 'col-child-element', 'type' => 'richtext', 'settings' => ['content' => '[probe] hidden column']]],
                    ]],
                ],
            ],
        ],
        [
            'id' => 'inactive-section',
            'active' => false,
            'settings' => ['custom_css' => 'color:purple'],
            'rows' => [[
                'id' => 'section-child-row',
                'cols' => [[
                    'id' => 'section-child-col',
                    'elements' => [['id' => 'section-child-element', 'type' => 'richtext', 'settings' => ['content' => '[probe] hidden section']]],
                ]],
            ]],
        ],
    ],
]);

try {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $publicHtml = jvb_render_layout($pdo, $layout);
    $check(str_contains($publicHtml, 'Visible heading'), 'active content renders publicly');
    $check(!str_contains($publicHtml, 'inactive-element')
        && !str_contains($publicHtml, 'inactive-row')
        && !str_contains($publicHtml, 'inactive-col')
        && !str_contains($publicHtml, 'inactive-section'),
        'inactive elements, columns, rows, and sections are omitted publicly');
    $check($GLOBALS['jvb_activity_filter_calls'] === 1 && $GLOBALS['jvb_activity_shortcode_calls'] === 0,
        'inactive branches do not invoke element filters or shortcode expansion');

    $publicCss = jvb_layout_css($layout, jvb_default_tokens());
    $check(str_contains($publicCss, 'active-element') && !str_contains($publicCss, 'inactive-element')
        && !str_contains($publicCss, 'inactive-row') && !str_contains($publicCss, 'inactive-col')
        && !str_contains($publicCss, 'inactive-section'),
        'inactive branches emit no public node CSS');

    $canvasHtml = jvb_render_layout($pdo, $layout, [], ['canvas' => true]);
    $check(str_contains($canvasHtml, 'data-jvb="inactive-element"')
        && str_contains($canvasHtml, 'data-jvb="inactive-row"')
        && str_contains($canvasHtml, 'data-jvb="inactive-col"')
        && str_contains($canvasHtml, 'data-jvb="inactive-section"'),
        'authenticated canvas retains inactive nodes for editing');
    $check(str_contains($canvasHtml, 'data-jvb-active="false" data-jvb-effective-active="false"'),
        'canvas annotates directly inactive nodes');
    $check(str_contains($canvasHtml, 'data-jvb="section-child-element"')
        && str_contains($canvasHtml, 'data-jvb-active="true" data-jvb-effective-active="false"'),
        'canvas annotates active descendants disabled by an inactive parent');
    $canvasCss = jvb_layout_css($layout, jvb_default_tokens(), true);
    $check(str_contains($canvasCss, 'inactive-element') && str_contains($canvasCss, 'inactive-section'),
        'canvas keeps inactive node CSS for faithful editing');

    $pdo->exec('CREATE TABLE jvb_templates (
        id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, type TEXT, layout_json TEXT,
        is_starter INTEGER DEFAULT 0, created_by INTEGER, created_at TEXT, updated_at TEXT
    )');
    $templateId = jvb_save_template($pdo, 'Inactive section', 'section', $layout['sections'][1], 1);
    $template = jvb_get_template($pdo, $templateId);
    $templateNode = jvb_normalize_template_layout((string)($template['layout_json'] ?? ''), 'section');
    $check(($templateNode['id'] ?? '') === 'inactive-section'
        && ($templateNode['active'] ?? null) === false
        && ($templateNode['rows'][0]['active'] ?? null) === true,
        'section templates preserve own and descendant activity metadata');
} catch (Throwable $error) {
    $failures[] = 'unexpected exception: ' . $error->getMessage();
    echo 'FAIL unexpected exception: ' . $error->getMessage() . PHP_EOL;
}

if ($failures !== []) {
    fwrite(STDERR, 'Jy Builder node activity contract failed: ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo "RESULT: ALL PASS\n";
