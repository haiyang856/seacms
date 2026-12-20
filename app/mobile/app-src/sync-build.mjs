import { cp, rm, readFile, readdir, writeFile } from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const here = path.dirname(fileURLToPath(import.meta.url))
const mobileRoot = path.resolve(here, '..')
const staging = path.join(mobileRoot, 'assets', '.mobile-build')

// 先构建到临时目录，再只同步入口、静态资源与 PWA 文件，避免清空 app-src。
const assetsRoot = path.join(mobileRoot, 'assets')
const previousAssets = await readdir(assetsRoot, { withFileTypes: true }).catch(() => [])
await cp(path.join(staging, 'assets'), assetsRoot, { recursive: true, force: true })
const freshAssets = new Set(await readdir(path.join(staging, 'assets')))
for (const entry of previousAssets) {
  if (entry.isFile() && !freshAssets.has(entry.name) && /^(?:index|hls|flv|dash\.all\.min)-.+\.(?:js|css)$/.test(entry.name)) {
    await rm(path.join(assetsRoot, entry.name), { force: true })
  }
}
await cp(path.join(staging, 'icons'), path.join(mobileRoot, 'icons'), { recursive: true, force: true })
for (const file of ['index.html', 'manifest.json', 'sw.js']) {
  await cp(path.join(staging, file), path.join(mobileRoot, file), { force: true })
}

const version = Date.now().toString(36)
const indexFile = path.join(mobileRoot, 'index.html')
let html = await readFile(indexFile, 'utf8')
html = html.replace(/(\.\/assets\/index-[^"'?]+\.(?:js|css))/g, `$1?v=${version}`)
await writeFile(indexFile, html)
// SW 缓存版本每次构建自动生成，避免手工维护漏改导致线上继续使用旧缓存。
const swFile = path.join(mobileRoot, 'sw.js')
let sw = await readFile(swFile, 'utf8')
sw = sw.replace(/const CACHE = '[^']*'/, `const CACHE = 'mujing-mobile-${version}'`)
await writeFile(swFile, sw)
await rm(staging, { recursive: true, force: true })
console.log('Mobile build synced to /app/mobile/')
