import { cp, rm, readFile, writeFile } from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const here = path.dirname(fileURLToPath(import.meta.url))
const tvRoot = path.resolve(here, '..')
const staging = path.join(tvRoot, 'assets', '.tv-build')

await rm(path.join(tvRoot, 'assets', 'tv-chunks'), { recursive: true, force: true })
await cp(path.join(staging, 'assets'), path.join(tvRoot, 'assets'), { recursive: true, force: true })
let html = await readFile(path.join(staging, 'index.html'), 'utf8')
const version = Date.now().toString(36)
html = html.replace(/((?:\.\/|\/)?assets\/tv-app\.(?:js|css))(?:\?v=[a-z0-9]+)?/gi, `$1?v=${version}`)
await writeFile(path.join(tvRoot, 'index.html'), html)
await rm(staging, { recursive: true, force: true })
console.log('TV build synced to /app/tv/')
