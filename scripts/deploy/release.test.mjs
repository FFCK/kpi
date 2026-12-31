// DPL-04 à DPL-07 (DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 7) — `make ci_scripts_test`, job CI `tests-ci-scripts`.
//
// Exerce scripts/deploy/release.sh sur une arborescence temporaire (KPI_ROOT), sans Docker : adopt, activate,
// current, prune et, pour le lot L3 (ART-01, ART-03), package, verify et install. `build` n'est testé que pour
// ses refus (il lance un conteneur).
import { test, describe, beforeEach, afterEach } from 'node:test'
import assert from 'node:assert/strict'
import { execFileSync, spawn } from 'node:child_process'
import {
  mkdtempSync, mkdirSync, writeFileSync, readFileSync, rmSync, existsSync, lstatSync, readlinkSync, readdirSync,
} from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const SCRIPT = join(dirname(fileURLToPath(import.meta.url)), 'release.sh')

let root
const appDir = (app = 'app2') => join(root, 'sources', app)
const release = (...args) => execFileSync('bash', [SCRIPT, ...args], {
  env: { ...process.env, KPI_ROOT: root },
  encoding: 'utf8',
  stdio: ['ignore', 'pipe', 'pipe'],
}).trim()
const releaseFails = (...args) => assert.throws(() => release(...args))

const writeTree = (base, files) => {
  for (const [path, content] of Object.entries(files)) {
    mkdirSync(dirname(join(base, path)), { recursive: true })
    writeFileSync(join(base, path), content)
  }
}

// Une version telle que `build` la laisse : public/, RELEASE, ASSETS (fichiers _nuxt propres à la version).
const makeRelease = (id, files, app = 'app2') => {
  const dir = join(appDir(app), '.releases', id)
  writeTree(dir, Object.fromEntries(Object.entries(files).map(([p, c]) => [`public/${p}`, c])))
  const assets = Object.keys(files).filter(p => p.startsWith('_nuxt/')).sort()
  writeFileSync(join(dir, 'ASSETS'), assets.length ? `${assets.join('\n')}\n` : '')
  return dir
}

const releases = (app = 'app2') => readdirSync(join(appDir(app), '.releases')).filter(n => !n.startsWith('.')).sort()

beforeEach(() => {
  root = mkdtempSync(join(tmpdir(), 'kpi-release-'))
  mkdirSync(appDir('app2'), { recursive: true })
})
afterEach(() => rmSync(root, { recursive: true, force: true }))

describe('adopt (DPL-04)', () => {
  test('range un .output dossier réel dans .releases/ et le remplace par un lien', () => {
    writeTree(join(appDir(), '.output'), { 'public/index.html': 'v0', 'public/_nuxt/v1/a.js': 'a' })

    release('adopt', 'app2')

    const output = join(appDir(), '.output')
    assert.ok(lstatSync(output).isSymbolicLink())
    const id = release('current', 'app2')
    assert.match(id, /^\d{14}-initial$/)
    assert.equal(readlinkSync(output), `.releases/${id}`)
    assert.equal(readFileSync(join(output, 'public/index.html'), 'utf8'), 'v0')
    assert.equal(readFileSync(join(appDir(), '.releases', id, 'ASSETS'), 'utf8'), '_nuxt/v1/a.js\n')
  })

  test('est idempotent', () => {
    writeTree(join(appDir(), '.output'), { 'public/index.html': 'v0' })
    release('adopt', 'app2')
    const id = release('current', 'app2')

    release('adopt', 'app2')

    assert.equal(release('current', 'app2'), id)
    assert.deepEqual(releases(), [id])
  })

  test('ne fait rien sans .output', () => {
    release('adopt', 'app2')
    assert.equal(existsSync(join(appDir(), '.output')), false)
    assert.equal(release('current', 'app2'), '')
  })
})

describe('activate', () => {
  test('bascule .output sur la version demandée', () => {
    makeRelease('20261220100000-aaaaaaaaaaaa', { 'index.html': 'A' })
    makeRelease('20261220110000-bbbbbbbbbbbb', { 'index.html': 'B' })

    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')
    assert.equal(readFileSync(join(appDir(), '.output/public/index.html'), 'utf8'), 'A')

    release('activate', 'app2', '20261220110000-bbbbbbbbbbbb')
    assert.equal(readFileSync(join(appDir(), '.output/public/index.html'), 'utf8'), 'B')
    assert.equal(release('current', 'app2'), '20261220110000-bbbbbbbbbbbb')
    assert.equal(existsSync(join(appDir(), '.output.next')), false)
  })

  test('adopte d\'abord un .output dossier réel (premier déploiement)', () => {
    writeTree(join(appDir(), '.output'), { 'public/index.html': 'old', 'public/_nuxt/v1/old.js': 'o' })
    makeRelease('20261220110000-bbbbbbbbbbbb', { 'index.html': 'B', '_nuxt/v2/new.js': 'n' })

    release('activate', 'app2', '20261220110000-bbbbbbbbbbbb')

    assert.equal(releases().length, 2)
    assert.equal(readFileSync(join(appDir(), '.output/public/_nuxt/v1/old.js'), 'utf8'), 'o')
  })

  test('DPL-06 : garde les fichiers _nuxt de la version active, sur une version seulement', () => {
    makeRelease('20261220100000-aaaaaaaaaaaa', { 'index.html': 'A', '_nuxt/vA/a.js': 'a' })
    makeRelease('20261220110000-bbbbbbbbbbbb', { 'index.html': 'B', '_nuxt/vB/b.js': 'b' })
    makeRelease('20261220120000-cccccccccccc', { 'index.html': 'C', '_nuxt/vC/c.js': 'c' })

    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')
    release('activate', 'app2', '20261220110000-bbbbbbbbbbbb')
    assert.equal(readFileSync(join(appDir(), '.output/public/_nuxt/vA/a.js'), 'utf8'), 'a')

    release('activate', 'app2', '20261220120000-cccccccccccc')
    assert.equal(readFileSync(join(appDir(), '.output/public/_nuxt/vB/b.js'), 'utf8'), 'b')
    assert.equal(existsSync(join(appDir(), '.output/public/_nuxt/vA/a.js')), false, 'pas de report en cascade')
  })

  test('ne remplace pas un fichier _nuxt de même nom de la nouvelle version', () => {
    makeRelease('20261220100000-aaaaaaaaaaaa', { 'index.html': 'A', '_nuxt/entry.js': 'old' })
    makeRelease('20261220110000-bbbbbbbbbbbb', { 'index.html': 'B', '_nuxt/entry.js': 'new' })
    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')

    release('activate', 'app2', '20261220110000-bbbbbbbbbbbb')

    assert.equal(readFileSync(join(appDir(), '.output/public/_nuxt/entry.js'), 'utf8'), 'new')
  })

  test('refuse une version absente ou un id invalide, sans toucher la version active', () => {
    makeRelease('20261220100000-aaaaaaaaaaaa', { 'index.html': 'A' })
    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')

    releaseFails('activate', 'app2', '20261220110000-bbbbbbbbbbbb')
    releaseFails('activate', 'app2', '../../etc')
    releaseFails('activate', 'app9', '20261220100000-aaaaaaaaaaaa')

    assert.equal(release('current', 'app2'), '20261220100000-aaaaaaaaaaaa')
  })

  test('DPL-05 : un lecteur ne voit jamais .output absent pendant des bascules répétées', async () => {
    makeRelease('20261220100000-aaaaaaaaaaaa', { 'index.html': 'A' })
    makeRelease('20261220110000-bbbbbbbbbbbb', { 'index.html': 'B' })
    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')

    const loop = spawn('bash', ['-c', `for i in $(seq 1 40); do
      bash "${SCRIPT}" activate app2 20261220110000-bbbbbbbbbbbb 2>/dev/null
      bash "${SCRIPT}" activate app2 20261220100000-aaaaaaaaaaaa 2>/dev/null
    done`], { env: { ...process.env, KPI_ROOT: root } })
    const done = new Promise(resolve => loop.on('exit', resolve))

    const index = join(appDir(), '.output/public/index.html')
    let reads = 0
    let running = true
    done.then(() => { running = false })
    while (running) {
      assert.match(readFileSync(index, 'utf8'), /^[AB]$/)
      reads++
      await new Promise(resolve => setImmediate(resolve))
    }
    assert.equal(await done, 0)
    assert.ok(reads > 0)
  })
})

describe('prune (DPL-07)', () => {
  test('garde la version active et les 2 plus récentes autres', () => {
    for (const id of ['20261220100000-a', '20261220110000-b', '20261220120000-c', '20261220130000-d', '20261220140000-e']) {
      makeRelease(id, { 'index.html': id })
    }
    mkdirSync(join(appDir(), '.releases', '.build-20261220150000-f'))
    release('activate', 'app2', '20261220110000-b')

    release('prune', 'app2')

    assert.deepEqual(releases(), ['20261220110000-b', '20261220130000-d', '20261220140000-e'])
    assert.equal(existsSync(join(appDir(), '.releases', '.build-20261220150000-f')), false)
  })

  test('ne supprime rien quand il y a peu de versions', () => {
    makeRelease('20261220100000-a', { 'index.html': 'a' })
    release('activate', 'app2', '20261220100000-a')

    release('prune', 'app2')

    assert.deepEqual(releases(), ['20261220100000-a'])
  })
})

describe('build : refus avant tout effet', () => {
  test('environnement, SHA et app vérifiés', () => {
    releaseFails('build', 'app2', 'dev', 'abcdef1234567')
    releaseFails('build', 'app2', 'preprod', 'not-a-sha')
    releaseFails('build', 'app9', 'preprod', 'abcdef1234567')
    releaseFails('build', 'app2', 'preprod')
    assert.equal(existsSync(join(appDir(), '.releases')), false)
  })
})

// Lot L3 (§ 6) : archive construite sur GitHub (package), contrôlée (verify) puis rangée (install) sur le VPS.
describe('package, verify, install (ART-01, ART-03)', () => {
  const SHA = 'abcdef0123456789abcdef0123456789abcdef01'
  const OTHER = '0'.repeat(40)
  const APPS = ['app2', 'app3', 'app4']
  let incoming

  beforeEach(() => { incoming = join(root, 'incoming') })

  // Un build tel que `nuxt generate` / `nuxt build` le laisse dans sources/<app>/.output.
  const makeBuild = (app, files = { 'public/index.html': app, 'public/_nuxt/v1/e.js': 'e' }) =>
    writeTree(join(appDir(app), '.output'), files)
  const sums = () => execFileSync('bash', ['-c', 'sha256sum *.tar.gz > SHA256SUMS'], { cwd: incoming })
  const packageAll = (sha = SHA) => {
    for (const app of APPS) {
      makeBuild(app)
      release('package', app, sha, incoming)
    }
    sums()
  }
  const archiveFile = (archive, member) =>
    execFileSync('tar', ['-xzOf', archive, member], { encoding: 'utf8' })

  test('package : archive <app>-<sha>.tar.gz du contenu de .output, avec un RELEASE au bon SHA', () => {
    makeBuild('app2')

    const archive = release('package', 'app2', SHA, incoming)

    assert.equal(archive, join(incoming, `app2-${SHA}.tar.gz`))
    assert.match(archiveFile(archive, './RELEASE'), new RegExp(`^app=app2\nsha=${SHA}\nbuilt_at=\\d{4}-`))
    assert.equal(archiveFile(archive, './public/index.html'), 'app2')
  })

  test('package : refuse un SHA incomplet, une app inconnue ou un build absent', () => {
    makeBuild('app2')
    releaseFails('package', 'app2', 'abcdef1', incoming)
    releaseFails('package', 'app9', SHA, incoming)
    releaseFails('package', 'app4', SHA, incoming)
    assert.equal(existsSync(join(incoming, `app4-${SHA}.tar.gz`)), false)
  })

  test('verify : trois archives au bon SHA et SHA256SUMS juste → accepté', () => {
    packageAll()
    assert.doesNotThrow(() => release('verify', incoming, SHA))
  })

  test('verify : SHA256SUMS absent ou faux → refus', () => {
    packageAll()
    writeFileSync(join(incoming, `app4-${SHA}.tar.gz`), 'altérée')
    releaseFails('verify', incoming, SHA)

    rmSync(join(incoming, 'SHA256SUMS'))
    releaseFails('verify', incoming, SHA)
  })

  test('verify : archive d\'un autre SHA (somme juste) ou archive manquante → refus', () => {
    packageAll(OTHER)
    for (const app of APPS) {
      execFileSync('mv', [join(incoming, `${app}-${OTHER}.tar.gz`), join(incoming, `${app}-${SHA}.tar.gz`)])
    }
    sums()
    releaseFails('verify', incoming, SHA)

    rmSync(incoming, { recursive: true })
    packageAll()
    rmSync(join(incoming, `app3-${SHA}.tar.gz`))
    sums()
    releaseFails('verify', incoming, SHA)
  })

  test('install : range l\'archive dans .releases/<id> sans toucher la version active', () => {
    makeRelease('20261220100000-aaaaaaaaaaaa', { 'index.html': 'A' })
    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')
    packageAll()
    rmSync(join(appDir('app2'), '.output'))
    release('activate', 'app2', '20261220100000-aaaaaaaaaaaa')

    const id = release('install', 'app2', join(incoming, `app2-${SHA}.tar.gz`), SHA)

    assert.match(id, new RegExp(`^\\d{14}-${SHA.slice(0, 12)}$`))
    const dir = join(appDir('app2'), '.releases', id)
    assert.equal(readFileSync(join(dir, 'public/index.html'), 'utf8'), 'app2')
    assert.match(readFileSync(join(dir, 'RELEASE'), 'utf8'), new RegExp(`^app=app2\nsha=${SHA}\n`))
    assert.equal(readFileSync(join(dir, 'ASSETS'), 'utf8'), '_nuxt/v1/e.js\n')
    assert.equal(release('current', 'app2'), '20261220100000-aaaaaaaaaaaa')
    assert.deepEqual(readdirSync(join(appDir('app2'), '.releases')).filter(n => n.startsWith('.')), [])
  })

  test('install : refuse l\'archive d\'une autre app ou d\'un autre SHA', () => {
    packageAll()
    const archive = join(incoming, `app2-${SHA}.tar.gz`)
    releaseFails('install', 'app4', archive, SHA)
    releaseFails('install', 'app2', archive, OTHER)
    releaseFails('install', 'app2', join(incoming, 'absente.tar.gz'), SHA)
    assert.equal(existsSync(join(appDir('app4'), '.releases')) ? releases('app4').length : 0, 0)
  })
})
