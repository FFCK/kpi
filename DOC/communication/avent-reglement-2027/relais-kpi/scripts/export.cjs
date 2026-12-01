// Exporte chaque <section class="visuel"> de visuels.html en PNG 1080×1350 (charte KPI).
// Usage (depuis la racine du dépôt, qui doit être servie : voir RELAIS_KPI.md) :
//   node DOC/communication/avent-reglement-2027/relais-kpi/scripts/export.cjs [dossier_de_sortie]
// Playwright : trouvé dans les node_modules de ce dossier, sinon dans ceux du kit de relais
// (`npm install` dans DOC/communication/visuels/kit-relais), sinon via NODE_PATH ou une installation globale.
// Par défaut, comme le kit de relais : ~/Documents/dev/kpi_exports/relais-kpi (hors du dépôt, jamais versionné).
const path = require('node:path')
const os = require('node:os')
const fs = require('node:fs')

const KIT_RELAIS = path.join(__dirname, '..', '..', '..', 'visuels', 'kit-relais')
const { chromium } = require(require.resolve('playwright', { paths: [__dirname, KIT_RELAIS, process.cwd()] }))

const PAGE_URL = 'http://127.0.0.1:8765/DOC/communication/avent-reglement-2027/relais-kpi/visuels.html'
const NOMS = { r1: 'relais-kpi-1-zero-papier', r2: 'relais-kpi-2-carton-noir', r3: 'relais-kpi-3-chrono-60-40' }
const outDir = process.argv[2] ?? path.join(os.homedir(), 'Documents', 'dev', 'kpi_exports', 'relais-kpi')

;(async () => {
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch()
  const page = await browser.newPage({ viewport: { width: 2400, height: 2200 }, deviceScaleFactor: 1 })
  await page.goto(PAGE_URL, { waitUntil: 'networkidle' })
  await page.evaluate(() => document.fonts.ready)
  for (const [id, nom] of Object.entries(NOMS)) {
    const file = path.join(outDir, `${nom}.png`)
    await page.locator(`#${id}`).screenshot({ path: file })
    console.log(file)
  }
  await browser.close()
})()
