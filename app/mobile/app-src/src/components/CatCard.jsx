import { apiGet } from '../api/client'
import { useRemote } from '../api/hooks'
import { posterUrl } from '../utils/format'
import SafeImage from './SafeImage'

export default function CatCard({ label, typeId, fallbackCover, onOpen }) {
  const { data } = useRemote(
    () => (typeId ? apiGet('videolist', { type: typeId, order: 'hit', pagesize: 1 }, { cache: 300 }) : Promise.resolve(null)),
    [typeId]
  )
  const coverVideo = data && data.list && data.list[0]
  const cover = coverVideo ? posterUrl(coverVideo) : fallbackCover
  return (
    <button type="button" className="cat-card" onClick={onOpen}>
      {cover ? <SafeImage src={cover} alt="" loading="lazy" /> : <span className="cat-card__fallback" />}
      <span className="cat-card__shade" />
      <strong>{label}</strong>
    </button>
  )
}
