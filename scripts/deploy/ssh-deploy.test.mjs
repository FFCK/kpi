// Déploiement via SSH depuis GitHub Actions (scripts/deploy/ssh-deploy.sh) — `make ci_scripts_test`
//
// Un faux `ssh` placé en tête du PATH simule le serveur : la commande `true` est la vérification de
// connexion, `rm … && mkdir …` prépare le dossier des archives (lot L3), le reste est l'appel au wrapper. Son
// comportement est piloté par FAKE_SSH_PROBE, FAKE_SSH_MKDIR et FAKE_SSH_RUN (code de sortie) ; un faux `scp`
// répond FAKE_SCP. Chaque appel est journalisé dans FAKE_SSH_LOG.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { mkdtempSync, writeFileSync, readFileSync, chmodSync, existsSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const SCRIPT = join(dirname(fileURLToPath(import.meta.url)), 'ssh-deploy.sh')
const SHA = 'a'.repeat(40)

function run ({ probe = 0, mkdir = 0, scp = 0, runCode = 0, env = {}, args = ['preprod', SHA] } = {}) {
  const dir = mkdtempSync(join(tmpdir(), 'ssh-deploy-'))
  const log = join(dir, 'ssh.log')
  const output = join(dir, 'github_output')
  writeFileSync(join(dir, 'ssh'), `#!/usr/bin/env bash
echo "ssh $*" >> "$FAKE_SSH_LOG"
if [ "\${@: -1}" = "true" ]; then exit "$FAKE_SSH_PROBE"; fi
case "$*" in *mkdir*) exit "$FAKE_SSH_MKDIR" ;; esac
echo "sortie du wrapper"
exit "$FAKE_SSH_RUN"
`)
  writeFileSync(join(dir, 'scp'), `#!/usr/bin/env bash
echo "scp $*" >> "$FAKE_SSH_LOG"
exit "$FAKE_SCP"
`)
  chmodSync(join(dir, 'ssh'), 0o755)
  chmodSync(join(dir, 'scp'), 0o755)
  const result = spawnSync('bash', [SCRIPT, ...args], {
    encoding: 'utf8',
    env: {
      PATH: `${dir}:${process.env.PATH}`,
      HOME: dir,
      SSH_HOST: 'vps.example',
      SSH_USER: 'deploy',
      SSH_PORT: '2222',
      SSH_KEY: '-----BEGIN OPENSSH PRIVATE KEY-----\nfausse\n-----END OPENSSH PRIVATE KEY-----',
      GITHUB_OUTPUT: output,
      CONNECT_TRIES: '3',
      CONNECT_PAUSE: '0',
      FAKE_SSH_LOG: log,
      FAKE_SSH_PROBE: String(probe),
      FAKE_SSH_RUN: String(runCode),
      FAKE_SSH_MKDIR: String(mkdir),
      FAKE_SCP: String(scp),
      ...env,
    },
  })
  const calls = existsSync(log) ? readFileSync(log, 'utf8').trim().split('\n') : []
  const out = existsSync(output) ? readFileSync(output, 'utf8') : ''
  return { ...result, calls, result: (out.match(/^result=(.*)$/m) || [])[1] }
}

test('serveur joignable, wrapper OK : result=ok, code 0, wrapper appelé avec env et SHA', () => {
  const r = run()
  assert.equal(r.status, 0)
  assert.equal(r.result, 'ok')
  assert.equal(r.calls.length, 2)
  assert.match(r.calls[1], /-p 2222 /)
  assert.match(r.calls[1], / deploy@vps\.example \/home\/deploy\/deploy-wrapper\.sh preprod a{40}$/)
  assert.match(r.stdout, /sortie du wrapper/)
})

test('serveur injoignable à chaque essai : result=unreachable, wrapper jamais appelé', () => {
  const r = run({ probe: 255 })
  assert.equal(r.status, 1)
  assert.equal(r.result, 'unreachable')
  assert.equal(r.calls.length, 3)
  assert.ok(r.calls.every((c) => c.endsWith(' true')))
})

test('injoignable puis joignable au 2e essai : le déploiement a lieu', () => {
  // Faux ssh dont la sonde répond 255 au 1er appel, 0 ensuite (compteur dans un fichier).
  const dir = mkdtempSync(join(tmpdir(), 'ssh-deploy-flaky-'))
  const counter = join(dir, 'n')
  writeFileSync(counter, '0')
  writeFileSync(join(dir, 'ssh'), `#!/usr/bin/env bash
echo "$*" >> "$FAKE_SSH_LOG"
if [ "\${@: -1}" = "true" ]; then
  n=$(cat "${counter}"); echo $((n + 1)) > "${counter}"
  [ "$n" -ge 1 ] && exit 0 || exit 255
fi
exit 0
`)
  chmodSync(join(dir, 'ssh'), 0o755)
  const r = run({ env: { PATH: `${dir}:${process.env.PATH}` } })
  assert.equal(r.status, 0)
  assert.equal(r.result, 'ok')
  assert.equal(readFileSync(counter, 'utf8').trim(), '2')
})

test('wrapper en échec : result=failed avec son code de sortie', () => {
  const r = run({ runCode: 3 })
  assert.equal(r.status, 3)
  assert.equal(r.result, 'failed')
})

test('connexion perdue pendant le wrapper (255 après la sonde) : result=failed, pas unreachable', () => {
  const r = run({ runCode: 255 })
  assert.equal(r.status, 255)
  assert.equal(r.result, 'failed')
})

test('la clé est passée en fichier (-i), mode non interactif, délai de connexion borné', () => {
  const r = run()
  assert.match(r.calls[0], /-i \S+/)
  assert.match(r.calls[0], /StrictHostKeyChecking=accept-new/)
  assert.match(r.calls[0], /BatchMode=yes/)
  assert.match(r.calls[0], /ConnectTimeout=\d+/)
})

// Lot L3 (DEPLOYMENT_ZERO_DOWNTIME.md § 6.2) : les archives construites sur GitHub sont copiées par scp dans
// /home/deploy/incoming/<sha>/, puis le wrapper les reçoit avec --artifacts.
const artifactsDir = () => {
  const dir = mkdtempSync(join(tmpdir(), 'ssh-deploy-artifacts-'))
  writeFileSync(join(dir, `app2-${SHA}.tar.gz`), 'a')
  writeFileSync(join(dir, 'SHA256SUMS'), 's')
  return dir
}
const INCOMING = `/home/deploy/incoming/${SHA}`

test('--artifacts : dossier préparé, archives copiées, puis wrapper appelé avec --artifacts', () => {
  const local = artifactsDir()
  const r = run({ args: ['preprod', SHA, '--artifacts', local] })
  assert.equal(r.status, 0)
  assert.equal(r.result, 'ok')
  assert.equal(r.calls.length, 4)
  assert.match(r.calls[1], new RegExp(`^ssh .* rm -rf ${INCOMING} && mkdir -p ${INCOMING}$`))
  assert.match(r.calls[2], /^scp .*-P 2222 /)
  assert.match(r.calls[2], /-i \S+ /)
  assert.ok(r.calls[2].includes(` ${local}/SHA256SUMS `) && r.calls[2].includes(` ${local}/app2-${SHA}.tar.gz `))
  assert.ok(r.calls[2].endsWith(` deploy@vps.example:${INCOMING}/`))
  assert.match(r.calls[3], new RegExp(`deploy-wrapper\\.sh preprod a{40} --artifacts ${INCOMING}$`))
})

test('--artifacts : copie impossible → result=unreachable (rien n\'est déployé), wrapper jamais appelé', () => {
  for (const failure of [{ scp: 1 }, { mkdir: 1 }]) {
    const r = run({ ...failure, args: ['preprod', SHA, '--artifacts', artifactsDir()] })
    assert.equal(r.status, 1)
    assert.equal(r.result, 'unreachable')
    assert.ok(!r.calls.some((c) => c.includes('deploy-wrapper.sh')))
  }
})

test('--artifacts : dossier local absent ou vide → refus sans se connecter', () => {
  const empty = mkdtempSync(join(tmpdir(), 'ssh-deploy-empty-'))
  for (const local of ['/nulle/part', empty]) {
    const r = run({ args: ['preprod', SHA, '--artifacts', local] })
    assert.equal(r.status, 2, local)
    assert.equal(r.calls.length, 0)
  }
})

test('mode expérimental : options transmises au wrapper, après --artifacts', () => {
  const local = artifactsDir()
  const r = run({ args: ['preprod', SHA, '--artifacts', local, '--experimental', '--branch', 'feature/scoring-v2', '--ttl', '24'] })
  assert.equal(r.status, 0)
  assert.match(r.calls.at(-1),
    new RegExp(`deploy-wrapper\\.sh preprod a{40} --artifacts ${INCOMING} --experimental --branch feature/scoring-v2 --ttl 24$`))
})

test('options refusées sans se connecter : branche ou TTL invalides, option inconnue, expérimental en prod', () => {
  const bad = [
    ['preprod', SHA, '--experimental', '--branch', 'x;rm -rf /', '--ttl', '24'],
    ['preprod', SHA, '--experimental', '--branch', 'a/../b', '--ttl', '24'],
    ['preprod', SHA, '--experimental', '--branch', 'feature/x', '--ttl', '999'],
    ['preprod', SHA, '--experimental', '--branch', 'feature/x'],
    ['preprod', SHA, '--branch', 'feature/x', '--ttl', '24'],
    ['production', SHA, '--experimental', '--branch', 'feature/x', '--ttl', '24'],
    ['preprod', SHA, '--check-expiry'],
    ['preprod', SHA, '--artifacts'],
  ]
  for (const args of bad) {
    const r = run({ args })
    assert.equal(r.status, 2, `args ${args.join(' ')}`)
    assert.equal(r.calls.length, 0)
  }
})

test('refuse un environnement ou un SHA invalide, sans se connecter', () => {
  for (const args of [['staging', SHA], ['preprod', 'abc'], ['production', `${SHA};rm`], ['preprod']]) {
    const r = run({ args })
    assert.equal(r.status, 2, `args ${args.join(' ')}`)
    assert.equal(r.calls.length, 0)
  }
})

test('variable SSH manquante : refus sans se connecter', () => {
  const r = run({ env: { SSH_HOST: '' } })
  assert.equal(r.status, 2)
  assert.equal(r.calls.length, 0)
})

// Le dépôt local a core.fileMode=false : un `chmod +x` n'y est pas enregistré. Sur le VPS (fileMode=true), un
// script en 100644 donne « Permission denied » au déploiement (Makefile, wrapper, workflows l'appellent
// directement). Corriger avec `git update-index --chmod=+x <fichier>`.
test('les scripts de scripts/deploy/ sont exécutables dans git (100755)', () => {
  const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..')
  const listing = spawnSync('git', ['ls-files', '-s', 'scripts/deploy/*.sh'], { cwd: root, encoding: 'utf8' })
  const entries = listing.stdout.trim().split('\n').filter(Boolean).map((l) => l.split(/\s+/))
  assert.ok(entries.length >= 3, 'scripts/deploy/*.sh introuvables')
  assert.deepEqual(entries.filter(([mode]) => mode !== '100755').map((e) => e[3]), [])
})
