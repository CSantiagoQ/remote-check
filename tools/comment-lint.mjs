import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { tokenize, isTokenComment } from '@csstools/css-tokenizer';
import { parse as parseJavaScript } from 'acorn';
import { parse as parseHtml } from 'parse5';
import { SaxesParser } from 'saxes';
import { Parser as YamlParser } from 'yaml';

const root = fileURLToPath(new URL('..', import.meta.url));
const phpTokenizer = fileURLToPath(new URL('./php-comment-tokens.php', import.meta.url));
const baselineFile = '.comment-baseline.json';
const bundledAssets = new Set([
    'public/css/sweetalert2.min.css',
    'public/css/w3.css',
    'public/js/face-api.min.js',
    'public/js/sweetalert2.all.min.js',
    'public/js/sweetalert2.min.js',
]);
const bundledDirectory = /^(?:public\/(?:assets\/(?:datatables|jquery)|liveness-app))\//;
const sourceKinds = [
    ['php', /(?:\.php$|^(?:builds|spark)$)/i],
    ['js', /\.(?:[cm]?js)$/i],
    ['css', /\.css$/i],
    ['html', /\.html?$/i],
    ['xml', /\.(?:xml(?:\.dist)?|svg)$/i],
    ['yaml', /\.ya?ml$/i],
    ['sql', /\.sql$/i],
    ['apache', /(?:^|\/)\.?htaccess$/],
    ['gitignore', /(?:^|\/)\.gitignore$/],
    ['robots', /(?:^|\/)robots\.txt$/],
];

export function sourceKind(path) {
    if (!bundledAssets.has(path) && !bundledDirectory.test(path)) {
        return sourceKinds.find(([, pattern]) => pattern.test(path))?.[0];
    }
}

function git(...args) {
    return execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
}

function scanJavaScript(source, kind, add) {
    for (const sourceType of kind ? [kind] : ['module', 'script']) {
        const comments = [];
        try {
            parseJavaScript(source, { ecmaVersion: 'latest', sourceType, allowHashBang: true, onComment: comments });
        } catch (error) {
            if (kind || sourceType === 'script') throw error;
            continue;
        }
        for (const { start, end } of comments) {
            if (start !== 0 || !source.startsWith('#!')) add(start, end, 'js');
        }
        return;
    }
}

function scanCss(source, add) {
    for (const token of tokenize({ css: source })) {
        if (isTokenComment(token)) add(token[2], token[3] + 1, 'css');
    }
}

function scriptKind(node) {
    const type = (node.attrs.find(({ name }) => name === 'type')?.value ?? '').trim().toLowerCase();
    if (type === 'module') return 'module';
    if (type === '' || /^(?:text|application)\/(?:x-)?(?:javascript|ecmascript)(?:\s*;|$)/.test(type)) return 'script';
}

function scanHtml(source, add) {
    function visit(node) {
        const loc = node.sourceCodeLocation;
        if (node.nodeName === '#comment' && loc) add(loc.startOffset, loc.endOffset, 'html');
        if (loc?.startTag && (node.tagName === 'style' || node.tagName === 'script')) {
            const start = loc.startTag.endOffset;
            const body = source.slice(start, loc.endTag?.startOffset ?? loc.endOffset);
            const addInside = (a, b, kind) => add(start + a, start + b, kind);
            if (node.tagName === 'style') scanCss(body, addInside);
            else if (scriptKind(node) && body.trim()) scanJavaScript(body, scriptKind(node), addInside);
        }
        for (const child of node.childNodes ?? []) visit(child);
        if (node.content) visit(node.content);
    }
    visit(parseHtml(source, { sourceCodeLocationInfo: true, scriptingEnabled: false }));
}

function scanPhp(source, spans, add) {
    const bytes = Buffer.from(source);
    const mask = (value) => value.replace(/[^\n]/g, ' ');
    let byteCursor = 0;
    let charCursor = 0;
    const html = [];
    for (const [kind, start, end] of spans) {
        const before = bytes.toString('utf8', byteCursor, start);
        const token = bytes.toString('utf8', start, end);
        charCursor += before.length;
        html.push(mask(before), kind === 'html' ? token : mask(token));
        if (kind === 'php') add(charCursor, charCursor + token.length, 'php');
        byteCursor = end;
        charCursor += token.length;
    }
    html.push(mask(bytes.toString('utf8', byteCursor)));
    scanHtml(html.join(''), add);
}

function scanXml(source, add) {
    const parser = new SaxesParser();
    parser.on('comment', () => {
        const start = source.lastIndexOf('<!--', parser.position);
        add(start, source.indexOf('-->', start) + 3, 'xml');
    });
    parser.write(source).close();
}

function scanYaml(source, add) {
    function visit(value) {
        if (!value || typeof value !== 'object') return;
        if (value.type === 'comment') add(value.offset, value.offset + value.source.length, 'yaml');
        if (value.type === 'error') throw new Error(value.message);
        for (const child of Object.values(value)) visit(child);
    }
    for (const token of new YamlParser().parse(source)) visit(token);
}

function scanSql(source, add) {
    const mariaDbTokens = /\/\*[\s\S]*?(?:\*\/|$)|--(?=[\x00-\x20]|$)[^\n]*|#[^\n]*|'(?:''|\\[\s\S]|[^'\\])*'|"(?:""|\\[\s\S]|[^"\\])*"|`(?:``|[^`])*`/g;
    for (const match of source.matchAll(mariaDbTokens)) {
        if (/^(?:\/\*|--|#)/.test(match[0])) add(match.index, match.index + match[0].length, 'sql');
    }
}

function scanLineComments(source, kind, add) {
    const pattern = { apache: /^[\t ]*#[^\n]*/gm, gitignore: /^#[^\n]*/gm, robots: /#[^\n]*/g }[kind];
    for (const match of source.matchAll(pattern)) {
        const start = match.index + match[0].indexOf('#');
        add(start, match.index + match[0].length, kind);
    }
}

export function collectComments(sources) {
    const files = [...sources].sort(([a], [b]) => (a > b) - (a < b)).flatMap(([path, source]) => {
        const kind = sourceKind(path);
        return kind ? [{ path, kind, source: source.replace(/\r\n?/g, '\n') }] : [];
    });
    const php = files.filter(({ kind }) => kind === 'php');
    const phpSpans = php.length ? JSON.parse(execFileSync('php', ['-d', 'short_open_tag=0', phpTokenizer], {
        input: JSON.stringify(Object.fromEntries(php.map(({ path, source }) => [path, source]))),
        encoding: 'utf8',
        maxBuffer: 8 * 1024 * 1024,
    })) : {};

    return files.flatMap(({ path, source, kind }) => {
        const comments = [];
        const add = (start, end, syntax) => {
            const fingerprint = createHash('sha256').update(`${syntax}\0${source.slice(start, end)}`).digest('hex');
            const line = source.slice(0, start).split('\n').length;
            comments.push({ path, line, syntax, fingerprint });
        };
        try {
            switch (kind) {
                case 'php': scanPhp(source, phpSpans[path], add); break;
                case 'js': scanJavaScript(source, undefined, add); break;
                case 'css': scanCss(source, add); break;
                case 'html': scanHtml(source, add); break;
                case 'xml': scanXml(source, add); break;
                case 'yaml': scanYaml(source, add); break;
                case 'sql': scanSql(source, add); break;
                default: scanLineComments(source, kind, add);
            }
        } catch (error) {
            throw new Error(`${path}: ${error.message}`, { cause: error });
        }
        return comments.sort((a, b) => a.line - b.line);
    });
}

export function makeBaseline(comments) {
    const paths = new Map();
    for (const { path, fingerprint } of comments) {
        if (!paths.has(path)) paths.set(path, new Map());
        const hashes = paths.get(path);
        hashes.set(fingerprint, (hashes.get(fingerprint) ?? 0) + 1);
    }
    return Object.fromEntries([...paths.keys()].sort().map((path) => [path, Object.fromEntries([...paths.get(path)].sort())]));
}

export function unexpectedComments(comments, baseline) {
    const seen = new Map();
    return comments.filter(({ path, fingerprint }) => {
        const key = `${path}\0${fingerprint}`;
        const count = (seen.get(key) ?? 0) + 1;
        seen.set(key, count);
        return count > (baseline[path]?.[fingerprint] ?? 0);
    });
}

export function baselineGrowth(current, previous) {
    return Object.entries(current).flatMap(([path, hashes]) => Object.entries(hashes).flatMap(([fingerprint, count]) => {
        const extra = count - (previous[path]?.[fingerprint] ?? 0);
        return extra > 0 ? [{ path, fingerprint, count: extra }] : [];
    }));
}

function readBaseline(json) {
    const baseline = JSON.parse(json);
    const isObject = (value) => value && typeof value === 'object' && !Array.isArray(value);
    if (!isObject(baseline) || Object.entries(baseline).some(([path, hashes]) => !sourceKind(path) || !isObject(hashes)
        || Object.keys(hashes).length === 0 || Object.entries(hashes).some(([hash, count]) => !/^[a-f0-9]{64}$/.test(hash)
            || !Number.isSafeInteger(count) || count < 1))) {
        throw new Error(`${baselineFile} must map source paths to non-empty fingerprint/count maps.`);
    }
    return baseline;
}

function previousBaseline() {
    const ref = process.env.COMMENT_BASE_REF;
    if (!ref) return null;
    if (!/^[a-f0-9]{40}$/.test(ref)) throw new Error('COMMENT_BASE_REF must be a full Git commit SHA.');
    const path = git('ls-tree', '--name-only', ref, '--', baselineFile).trim();
    return path ? readBaseline(git('show', `${ref}:${baselineFile}`)) : null;
}

function main(args) {
    const [mode] = args;
    if (args.length > 1 || (mode && !['--inventory', '--prune'].includes(mode))) {
        throw new Error('Usage: node tools/comment-lint.mjs [--inventory | --prune]');
    }
    const paths = git('ls-files', '-z', '--cached', '--others', '--exclude-standard').split('\0');
    const sources = new Map([...new Set(paths)].filter((path) => sourceKind(path) && existsSync(join(root, path)))
        .map((path) => [path, readFileSync(join(root, path), 'utf8')]));
    const comments = collectComments(sources);
    if (mode === '--inventory') {
        console.log(JSON.stringify(comments, null, 2));
        return;
    }
    const baseline = readBaseline(readFileSync(join(root, baselineFile), 'utf8'));
    const current = makeBaseline(comments);
    const unexpected = unexpectedComments(comments, baseline);
    for (const item of unexpected) console.error(`${item.path}:${item.line}: new or changed ${item.syntax} comment`);
    if (mode === '--prune') {
        if (unexpected.length) process.exitCode = 1;
        else console.log(JSON.stringify(current, null, 2));
        return;
    }
    const stale = baselineGrowth(baseline, current);
    for (const { path, fingerprint, count } of stale) {
        console.error(`${path}: remove ${count} stale baseline occurrence(s) of ${fingerprint}`);
    }
    const prior = previousBaseline();
    const growth = prior ? baselineGrowth(baseline, prior) : [];
    for (const { path, fingerprint, count } of growth) {
        console.error(`${path}: baseline grew by ${count} occurrence(s) of ${fingerprint} versus the PR base`);
    }
    if (unexpected.length || stale.length || growth.length) process.exitCode = 1;
    else console.log(`No new comments. ${comments.length} baseline occurrence(s) in ${sources.size} source files.`);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try {
        main(process.argv.slice(2));
    } catch (error) {
        console.error(error.message);
        process.exitCode = 1;
    }
}
