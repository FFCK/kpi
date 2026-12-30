// Capture des mails de préprod (DOC/specs/PREPROD_MAIL_CAPTURE.md). Nécessite Docker (`docker compose config`,
// sans démarrer de conteneur) : `make compose_mail_test`, job CI lint-docker.
import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('../../', import.meta.url))
const REQUIRED = { HOST_MEDIA_PATH: '/tmp/media', PDF_LINK_SECRET: 'x', GOTENBERG_PASSWORD: 'x' }

const services = (environment) => JSON.parse(execFileSync('docker', [
  'compose', '--env-file', 'docker/.env.dist', '-f', `docker/compose.${environment}.yaml`, 'config', '--format', 'json',
], { cwd: root, env: { ...process.env, ...REQUIRED }, encoding: 'utf8' })).services

const preprod = services('preprod')
const prod = services('prod')
const mailSenders = [preprod.kpi_preprod, preprod.api2_preprod]
const msmtprcOf = service => service.volumes.find(volume => volume.target === '/etc/msmtprc')

test('MAIL-01 : en préprod, sendmail (legacy et api2) lit la configuration du dépôt, jamais le relais de l\'hôte', () => {
  for (const service of mailSenders) {
    assert.equal(msmtprcOf(service).source, `${root}docker/config/msmtprc.preprod-mailpit`)
    assert.equal(msmtprcOf(service).read_only, true)
  }
})

test('MAIL-02 : cette configuration remet tout à Mailpit', () => {
  const msmtprc = readFileSync(`${root}docker/config/msmtprc.preprod-mailpit`, 'utf8')
  assert.match(msmtprc, /^host mailpit_preprod$/m)
  assert.match(msmtprc, /^port 1025$/m)
  assert.ok(preprod.mailpit_preprod)
})

test('MAIL-03 : le DSN d\'api2 est imposé à Mailpit, quel que soit son .env sur le serveur', () => {
  assert.equal(preprod.api2_preprod.environment.MAILER_DSN, 'smtp://mailpit_preprod:1025')
})

test('MAIL-04 : Mailpit ne publie aucun port et ne relaie rien', () => {
  const mailpit = preprod.mailpit_preprod
  assert.equal(mailpit.ports, undefined)
  assert.deepEqual(Object.keys(mailpit.environment).filter(name => /RELAY|FORWARD/.test(name)), [])
})

test('MAIL-05 : l\'interface est sous /mailpit/, devant les routeurs du site', () => {
  const { labels, environment } = preprod.mailpit_preprod
  assert.match(labels['traefik.http.routers.mailpit_preprod.rule'], /PathPrefix\(`\/mailpit`\)/)
  assert.ok(Number(labels['traefik.http.routers.mailpit_preprod.priority']) > 60)
  assert.equal(environment.MP_WEBROOT, 'mailpit')
  assert.equal(labels['traefik.http.services.mailpit_preprod.loadbalancer.server.port'], '8025')
})

test('MAIL-06 : sans MAILPIT_UI_AUTH, l\'interface reste fermée (mot de passe aléatoire)', () => {
  assert.match(preprod.mailpit_preprod.entrypoint.join(' '), /MP_UI_AUTH:-kpi:.*\/dev\/urandom/)
})

test('MAIL-07 : la prod garde le relais de l\'hôte et n\'a pas de Mailpit', () => {
  assert.deepEqual(Object.keys(prod).filter(name => name.startsWith('mailpit')), [])
  for (const service of [prod.kpi, prod.api2]) {
    assert.equal(msmtprcOf(service).source, '/etc/msmtprc')
    assert.equal(service.environment.MAILER_DSN, undefined)
  }
})
