export function parsePlaySources(raw) {
  if (!raw) return []
  return String(raw)
    .split('$$$')
    .filter((group) => group !== '')
    .map((group) => {
      const parts = group.split('$$')
      const name = (parts[0] || '线路').trim()
      const rest = parts[1] || ''
      const episodes = rest
        .split('#')
        .map((item, index) => {
          const fields = item.split('$')
          return {
            index,
            name: (fields[0] || `第${index + 1}集`).trim(),
            url: (fields[1] || '').trim(),
            player: (fields[2] || '').trim()
          }
        })
        .filter((ep) => ep.url)
      return { name, episodes }
    })
    .filter((source) => source.episodes.length > 0)
}

export function firstPlayable(sources) {
  if (!Array.isArray(sources)) return null
  for (let i = 0; i < sources.length; i += 1) {
    if (sources[i].episodes.length) {
      return { source: i, episode: 0 }
    }
  }
  return null
}

export function isHls(url) {
  return /\.m3u8(\?.*)?$/i.test(String(url || ''))
}

export function isNativeVideo(url) {
  return /\.(mp4|webm|ogg|mov)(\?.*)?$/i.test(String(url || ''))
}
