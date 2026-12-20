import { resolveAsset } from '../api/client'

export function posterUrl(video) {
  const pic = video && (video.pic || video.v_pic || video.spic || video.v_spic)
  return resolveAsset(pic)
}

export function scoreText(score) {
  const num = Number(score)
  if (!num || Number.isNaN(num)) return ''
  return Math.min(10, num).toFixed(1)
}

export function noteText(video) {
  if (!video) return ''
  return video.note || video.v_note || ''
}

export function subtitleOf(video) {
  if (!video) return ''
  const nickname = video.nickname || video.v_nickname || ''
  if (nickname) return nickname
  const meta = [yearText(video), areaText(video)].filter(Boolean).join(' · ')
  return meta || noteText(video)
}

export function yearText(video) {
  if (!video) return ''
  const year = video.year || video.v_publishyear || ''
  return year && String(year) !== '0' ? year : ''
}

export function areaText(video) {
  if (!video) return ''
  const area = video.area || video.v_publisharea || ''
  return area && String(area) !== '0' ? area : ''
}

export function hitText(hit) {
  const num = Number(hit) || 0
  if (num >= 10000) return `${(num / 10000).toFixed(1)}万`
  return String(num)
}

export function scoreCount(video) {
  const num = Number((video && (video.scorenum || video.v_scorenum)) || 0)
  return num
}

export function initialOf(name) {
  return String(name || '影').trim().slice(0, 1)
}

export function stripHtml(html) {
  if (!html) return ''
  return String(html)
    .replace(/<(script|style)[^>]*>[\s\S]*?<\/\1>/gi, '')
    .replace(/&amp;/gi, '&')
    .replace(/&nbsp;/gi, ' ')
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&quot;/gi, '"')
    .replace(/&#39;/g, "'")
    .replace(/<br\s*\/?>/gi, '\n')
    .replace(/<\/(p|div|li|ul|ol|h[1-6]|tr|section|article)>/gi, '\n')
    .replace(/<[^>]*>/g, '')
    .replace(/&ldquo;|&rdquo;/gi, '"')
    .replace(/&lsquo;|&rsquo;/gi, "'")
    .replace(/&mdash;/gi, '—')
    .replace(/&hellip;/gi, '…')
    .replace(/[ \t]+\n/g, '\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim()
}

// 管理员回复被追加在 msg 末尾的 <span>管理员回复： …</span> 中，拆出来单独换行渲染
const ADMIN_REPLY_RE = /<span>\s*管理员回复：\s*([\s\S]*?)<\/span>/g
export function splitAdminReply(raw) {
  const replies = []
  const content = String(raw || '').replace(ADMIN_REPLY_RE, (match, body) => {
    const text = stripHtml(body).replace(/\n{2,}/g, '\n').trim()
    if (text) replies.push(text)
    return ''
  })
  return { content, replies }
}

export function timeAgo(ts) {
  const time = Number(ts) || 0
  if (!time) return ''
  const diff = Date.now() / 1000 - time
  if (diff < 60) return '刚刚'
  if (diff < 3600) return `${Math.floor(diff / 60)}分钟前`
  if (diff < 86400) return `${Math.floor(diff / 3600)}小时前`
  if (diff < 86400 * 30) return `${Math.floor(diff / 86400)}天前`
  const d = new Date(time * 1000)
  return `${d.getMonth() + 1}月${d.getDate()}日`
}

export function formatDate(ts) {
  const time = Number(ts) || 0
  if (!time) return ''
  const d = new Date(time * 1000)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export function distinctTypes(types) {
  if (!Array.isArray(types)) return []
  return types.filter((item) => item && Number(item.id) > 0 && !String(item.name).includes('新闻') && !String(item.name).includes('资讯') && !String(item.name).includes('八卦'))
}
