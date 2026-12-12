import assert from 'node:assert/strict';
import test from 'node:test';
import { baselineGrowth, collectComments, makeBaseline, sourceKind, unexpectedComments } from './comment-lint.mjs';

function scan(path, source) {
    return collectComments(new Map([[path, source]]));
}

function locations(path, source) {
    return scan(path, source).map(({ line, syntax }) => [line, syntax]);
}

test('uses PHP tokens and scans markup, script, and CSS in a PHP template', () => {
    const template = [
        '<?php $literal = "😀 /* not a comment */"; ?>',
        '<?php /** phpdoc */ $value = 1; # PHP comment',
        '?>',
        '<!-- HTML -->',
        '<template><!-- template comment --></template>',
        '<script type="module">export const url = "https://example.test"; // JS</script>',
        '<script type="application/json">{"example":"<!-- not HTML -->"}</script>',
        '<style>a { color: /* CSS */ red; }</style>',
        '<textarea><!-- plain text --></textarea>',
    ].join('\r\n');
    assert.deepEqual(locations('app/Views/example.php', template), [
        [2, 'php'], [2, 'php'], [4, 'html'], [5, 'html'], [6, 'js'], [8, 'css'],
    ]);
    assert.deepEqual(locations('spark', '#!/usr/bin/env php\n<?php # actual comment\n'), [[2, 'php']]);
});

test('detects JS comments without matching URLs, regexes, hashbangs, or template text', () => {
    const source = [
        '#!/usr/bin/env node',
        'const url = "https://example.test";',
        'const regex = /[//]/;',
        'const text = `/* literal */ ${1 /* inside expression */}`;',
        '// line comment',
        '/* block comment */',
    ].join('\n');
    assert.deepEqual(locations('example.mjs', source), [[4, 'js'], [5, 'js'], [6, 'js']]);
    assert.deepEqual(locations('example.cjs', 'with ({x: 1}) { /* script-only */ }'), [[1, 'js']]);
    assert.throws(() => scan('broken.js', 'const ='), /broken\.js:/);
});

test('detects CSS comments inside declaration values but not inside strings and URL tokens', () => {
    const source = 'a { content: "/* literal */"; background: url(/example/*literal*/); color: /* CSS */ red; }\n/* block */';
    assert.deepEqual(locations('example.css', source), [[1, 'css'], [2, 'css']]);
});

test('detects XML comments with source offsets but leaves CDATA unchanged', () => {
    const source = '<x>😀<![CDATA[<!-- literal -->]]>\r\n<!-- one -->\r\n<!-- two\r\nlines --></x>';
    const result = scan('phpunit.xml.dist', source);
    assert.deepEqual(result.map(({ line, syntax }) => [line, syntax]), [[2, 'xml'], [3, 'xml']]);
    assert.equal(result[0].fingerprint, scan('example.svg', '<x><!-- one --></x>')[0].fingerprint);
});

test('uses YAML tokens so block scalars, quoted strings, and plain scalar fragments are ignored', () => {
    const source = 'a: "foo # string" # end\nb: |\n  # scalar\nc: token#fragment\n# real';
    assert.deepEqual(locations('workflow.yml', source), [[1, 'yaml'], [5, 'yaml']]);
});

test('recognizes MariaDB SQL and line-based config syntax', () => {
    const source = "SELECT '/* literal */', '# literal', 'it\\'s -- not a comment', `a#b`;\n-- true\n# true\n/* true */";
    assert.deepEqual(locations('example.sql', source), [[2, 'sql'], [3, 'sql'], [4, 'sql']]);
    assert.deepEqual(locations('public/.htaccess', '  # real\nRewriteRule ^a#b$ -\n'), [[1, 'apache']]);
    assert.deepEqual(locations('.gitignore', '\\#literal\n #pattern\n# real\n'), [[3, 'gitignore']]);
    assert.deepEqual(locations('public/robots.txt', 'User-agent: * # real'), [[1, 'robots']]);
});

test('excludes known vendored and generated assets, not every minified filename', () => {
    assert.equal(sourceKind('public/liveness-app/index.html'), undefined);
    assert.equal(sourceKind('public/assets/datatables/datatables.min.js'), undefined);
    assert.equal(sourceKind('public/css/w3.css'), undefined);
    assert.equal(sourceKind('public/js/face-api.min.js'), undefined);
    assert.equal(sourceKind('public/js/new.min.js'), 'js');
});

test('ratchets by path, fingerprint, and count, ignoring line movement and CRLF', () => {
    const before = scan('example.js', '/* legacy\ncomment */\n// repeat\n// repeat');
    const baseline = makeBaseline(before);
    const after = scan('example.js', 'const x = 1;\r\n/* legacy\r\ncomment */\r\n// repeat');
    const trimmed = makeBaseline(after);
    assert.deepEqual(unexpectedComments(after, baseline), []);
    assert.deepEqual(baselineGrowth(trimmed, baseline), []);
    assert.deepEqual(baselineGrowth(baseline, trimmed), [
        { path: 'example.js', fingerprint: before[1].fingerprint, count: 1 },
    ]);

    const duplicate = scan('example.js', '// repeat\n// repeat\n// repeat');
    const rewrite = scan('example.js', '/* changed */\n// repeat');
    const moved = scan('renamed.js', '// repeat');
    assert.deepEqual(unexpectedComments(duplicate, baseline), [duplicate[2]]);
    assert.deepEqual(unexpectedComments(rewrite, baseline), [rewrite[0]]);
    assert.deepEqual(unexpectedComments(moved, baseline), moved);
    assert.deepEqual(baselineGrowth(makeBaseline(rewrite), baseline), [
        { path: 'example.js', fingerprint: rewrite[0].fingerprint, count: 1 },
    ]);
});
