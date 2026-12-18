const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const fs = require('fs');
const path = require('path');
const pkg = require('./package.json');

const REPOSITORY = 'https://github.com/gaboofry/fs-team-manager';

/**
 * Generated file -> human-readable source file it is compiled from.
 *
 * The mapping ends up in the header of every generated asset so that the
 * source of a compiled file can be located without any external tooling
 * (WordPress.org guidelines 1 and 4).
 */
const SOURCE_OF = {
    'admin.js': 'src/admin/admin.js',
    'admin.css': 'src/admin/admin.scss',
    'admin-rtl.css': 'src/admin/admin.scss',
    'frontend.js': 'src/frontend/frontend.js',
    'frontend.css': 'src/frontend/frontend.scss',
    'frontend-rtl.css': 'src/frontend/frontend.scss',
    'design.js': 'src/design/design.js',
    'blocks/fussball-widget/index.js': 'src/blocks/fussball-widget/index.js',
    'blocks/tables-overview/index.js': 'src/blocks/tables-overview/index.js',
};

const header = (fileName) => [
    '/*! Fabriel Team Manager v' + pkg.version,
    ' *',
    ' * This file is GENERATED - do not edit it directly.',
    ' * Source file:  ' + (SOURCE_OF[fileName] || 'src/'),
    ' * Rebuild with: npm ci && npm run build',
    ' * Source code:  ' + REPOSITORY,
    ' *',
    ' * @package   fabriel-team-manager',
    ' * @author    Fabriel Software (https://fabrielsoftware.de/)',
    ' * @copyright Fabriel Software',
    ' * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later',
    ' * @link      https://teammanager.fabrielsoftware.de/',
    ' */',
    '',
].join('\n');

/**
 * Prepends the header to every emitted JS and CSS file.
 *
 * Runs in the very last asset stage, after minification, so the header cannot
 * be dropped by the minifier.
 */
class SourceHeaderPlugin {
    apply(compiler) {
        const { Compilation, sources } = compiler.webpack;

        compiler.hooks.thisCompilation.tap('SourceHeaderPlugin', (compilation) => {
            compilation.hooks.processAssets.tap(
                {
                    name: 'SourceHeaderPlugin',
                    stage: Compilation.PROCESS_ASSETS_STAGE_REPORT,
                },
                (assets) => {
                    Object.keys(assets).forEach((fileName) => {
                        if (!/\.(js|css)$/.test(fileName)) {
                            return;
                        }
                        compilation.updateAsset(
                            fileName,
                            (old) => new sources.ConcatSource(new sources.RawSource(header(fileName)), old)
                        );
                    });
                }
            );
        });
    }
}

/**
 * Prüft bei jedem Build, ob alle Versionsangaben im Plugin übereinstimmen
 * (Plugin-Header, FS_TM_VERSION, readme.txt, package.json, package-lock.json
 * sowie alle block.json-Dateien unter src/ und build/).
 *
 * Bricht den Build bei jeder Abweichung ab, damit fehlerhafte Stände lokal
 * auffallen und nicht erst im WordPress.org-Release-Workflow.
 */
class VersionConsistencyPlugin {
    readJsonVersion(filePath, pick) {
        const raw = fs.readFileSync(filePath, 'utf8');
        const data = JSON.parse(raw);
        return String(pick(data) || '').trim();
    }

    listBlockJsonFiles(baseDir) {
        if (!fs.existsSync(baseDir)) {
            return [];
        }
        return fs
            .readdirSync(baseDir, { withFileTypes: true })
            .filter((entry) => entry.isDirectory())
            .map((entry) => path.join(baseDir, entry.name, 'block.json'))
            .filter((filePath) => fs.existsSync(filePath));
    }

    collectMismatches(includeBuildDir) {
        const root = __dirname;
        const errors = [];

        const mainFile = path.join(root, 'fabriel-team-manager.php');
        const mainContent = fs.readFileSync(mainFile, 'utf8');
        const headerMatch = mainContent.match(/^\s*\*\s*Version:\s*(\S+)/m);
        const constMatch = mainContent.match(/define\(\s*'FS_TM_VERSION'\s*,\s*'([^']+)'\s*\)/);

        if (!headerMatch) {
            errors.push('fabriel-team-manager.php: Plugin-Header "Version:" nicht gefunden.');
            return { expected: null, errors };
        }

        const expected = headerMatch[1].trim();
        const check = (label, actual) => {
            if (actual !== expected) {
                errors.push(`  - ${label}: ${actual || '(fehlt)'} != ${expected}`);
            }
        };

        check('fabriel-team-manager.php (FS_TM_VERSION)', constMatch ? constMatch[1].trim() : '');

        const readmeContent = fs.readFileSync(path.join(root, 'readme.txt'), 'utf8');
        const stableMatch = readmeContent.match(/^Stable tag:\s*(\S+)/m);
        check('readme.txt (Stable tag)', stableMatch ? stableMatch[1].trim() : '');

        check(
            'package.json (version)',
            this.readJsonVersion(path.join(root, 'package.json'), (data) => data.version)
        );

        const lockPath = path.join(root, 'package-lock.json');
        if (fs.existsSync(lockPath)) {
            check(
                'package-lock.json (version)',
                this.readJsonVersion(lockPath, (data) => data.version)
            );
            check(
                'package-lock.json (packages[""].version)',
                this.readJsonVersion(lockPath, (data) => data.packages && data.packages[''] && data.packages[''].version)
            );
        }

        const srcBlockFiles = this.listBlockJsonFiles(path.join(root, 'src', 'blocks'));
        if (srcBlockFiles.length === 0) {
            errors.push('  - src/blocks/*/block.json: keine block.json-Dateien gefunden.');
        }
        srcBlockFiles.forEach((filePath) => {
            const rel = path.relative(root, filePath).replace(/\\/g, '/');
            check(rel, this.readJsonVersion(filePath, (data) => data.version));
        });

        if (includeBuildDir) {
            const buildBlockFiles = this.listBlockJsonFiles(path.join(root, 'build', 'blocks'));
            if (buildBlockFiles.length !== srcBlockFiles.length) {
                errors.push(
                    `  - build/blocks/*/block.json: Anzahl (${buildBlockFiles.length}) weicht von src/blocks (${srcBlockFiles.length}) ab.`
                );
            }
            buildBlockFiles.forEach((filePath) => {
                const rel = path.relative(root, filePath).replace(/\\/g, '/');
                check(rel, this.readJsonVersion(filePath, (data) => data.version));
            });
        }

        return { expected, errors };
    }

    formatError(expected, errors) {
        const heading = expected
            ? `Versionsabweichung erkannt (erwartet ${expected} laut Plugin-Header in fabriel-team-manager.php):`
            : 'Versionsprüfung fehlgeschlagen:';
        return [heading, ...errors].join('\n');
    }

    apply(compiler) {
        const { WebpackError } = compiler.webpack;

        compiler.hooks.afterEmit.tap('VersionConsistencyPlugin', (compilation) => {
            const { expected, errors } = this.collectMismatches(true);
            if (errors.length > 0) {
                compilation.errors.push(new WebpackError(this.formatError(expected, errors)));
            }
        });
    }
}

module.exports = {
    ...defaultConfig,
    entry: {
        'blocks/fussball-widget/index': path.resolve(__dirname, 'src/blocks/fussball-widget/index.js'),
        'blocks/tables-overview/index': path.resolve(__dirname, 'src/blocks/tables-overview/index.js'),
        'admin': path.resolve(__dirname, 'src/admin/admin.js'),
        'frontend': path.resolve(__dirname, 'src/frontend/frontend.js'),
        'design': path.resolve(__dirname, 'src/design/design.js'),
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(__dirname, 'build'),
        filename: '[name].js',
    },
    plugins: [
        ...(defaultConfig.plugins || []),
        // Source reference and license header on all emitted JS/CSS files.
        new SourceHeaderPlugin(),
        // Stellt lokale Versionskonsistenz ueber alle Plugin- und Block-Dateien sicher.
        new VersionConsistencyPlugin(),
    ],
};
