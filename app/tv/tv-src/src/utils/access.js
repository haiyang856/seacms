export function normalizeAccess(data) {
  if (!data) return null
  if (data.access && typeof data.access === 'object') {
    return {
      ...data.access,
      points_name: data.points_name || data.access.points_name,
      password_qr: data.play_password_qr || data.access.password_qr
    }
  }
  return data
}

export function episodeAccess(access, sourceIndex, episodeIndex) {
  const sources = access?.sources || []
  const wantedSource = Math.max(0, Number(sourceIndex) || 0)
  const source = sources.find((item) => Number(item.index) === wantedSource) || sources[wantedSource] || sources[0]
  const episodes = source?.episodes || []
  return episodes.find((item) => Number(item.index) === Number(episodeIndex)) || {
    index: Number(episodeIndex) || 0,
    chargeable: true,
    purchased: false,
    accessible: false,
    price: Number(access?.money) || 0,
    missing: true
  }
}

export function trialSeconds(access, episode) {
  if (!access || !episode?.chargeable || episode.accessible) return 0
  return Math.max(0, Number(access.try_seconds) || 0)
}

export function episodeBadge(access, episode) {
  if (!episode?.chargeable) return null
  if (episode.purchased) return { type: 'purchased', label: '已购' }
  if (access?.pay_all || episode.accessible) return { type: 'vip', label: '会员' }
  return { type: 'charge', label: '收费' }
}

export function formatPersonList(value) {
  return String(value || '')
    .split(/\s*[,，、/|;；]\s*|\s{2,}/)
    .map((item) => item.trim())
    .filter(Boolean)
    .join(' ')
}

export function formatTrialCountdown(seconds) {
  const total = Math.max(0, Math.ceil(Number(seconds) || 0))
  const minutes = Math.floor(total / 60)
  const rest = total % 60
  return `${String(minutes).padStart(2, '0')}:${String(rest).padStart(2, '0')}`
}
