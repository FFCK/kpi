// Exporte chaque <section class="visuel"> de visuels.html en PNG 1080×1350.
// Prérequis : servir la racine du dépôt (README.md).  Usage : npm run export [dossier]
import { chromium } from "playwright";
import { homedir } from "node:os";
import { mkdirSync } from "node:fs";

const PAGE = "http://127.0.0.1:8765/DOC/communication/phase0-bascule-europe/visuels.html";
const OUT = process.argv[2] ?? `${homedir()}/Documents/dev/kpi_exports/phase0-bascule-europe`;
const NAMES: Record<string, string> = {
  v1: "phase0-1-site-change-d-habit",
  v2: "phase0-2-save-the-date-europe-2027",
};

(async () => {
  mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
  const page = await browser.newPage({ viewport: { width: 2400, height: 1500 } });
  try {
    await page.goto(PAGE, { waitUntil: "networkidle" });
    await page.evaluate(() => document.fonts.ready);
    for (const [id, name] of Object.entries(NAMES)) {
      await page.locator(`#${id}`).screenshot({ path: `${OUT}/${name}.png` });
      console.log(`${OUT}/${name}.png`);
    }
  } finally {
    await browser.close();
  }
})();
