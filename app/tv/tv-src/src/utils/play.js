import { formatEpisodeName } from '../api/client'

export function parsePlaySources(raw) {
  if (!raw) return []
  return String(raw).split('$$$').filter((group) => group !== '').map((group, groupIndex) => {
    const parts = group.split('$$')
    const name = (parts[0] || `线路${groupIndex + 1}`).trim()
    const rest = parts[1] || ''
    const episodes = rest.split('#').filter((item) => item !== '').map((item, index) => {
      const fields = item.split('$')
      return {
        name: formatEpisodeName(fields[0], index),
        url: (fields[1] || '').trim(),
        player: (fields[2] || '').trim()
      }
    }).filter((episode) => episode.url)
    return { name: name || `线路${groupIndex + 1}`, episodes }
  }).filter((source) => source.episodes.length)
}

export function isHls(url) {
  return /\.m3u8(\?.*)?$/i.test(String(url || ''))
}

export function isNativeVideo(url) {
  return /\.(mp4|webm|ogg|mov|m4v)(\?.*)?$/i.test(String(url || ''))
}

export function playableUrl(url) {
  if (!url) return ''
  let value = String(url).trim()
  if (value.startsWith('//')) value = `${window.location.protocol}${value}`
  if (window.location.protocol === 'https:' && /^http:\/\//i.test(value)) value = value.replace(/^http:\/\//i, 'https://')
  if (/^https?:\/\//i.test(value) || /^(blob:|data:)/i.test(value)) return value
  return ''
}
