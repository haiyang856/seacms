import { useNavigate } from 'react-router-dom'
import { useInfiniteScroll, useVideoFeed } from '../api/hooks'
import PosterCard from '../components/PosterCard'
import SafeImage from '../components/SafeImage'
import SectionHeader from '../components/SectionHeader'
import { PosterSkeleton } from '../components/Skeleton'
import { PlayIcon, SearchIcon } from '../components/Icons'
import { subtitleOf } from '../utils/format'

export default function Short() {
  const navigate = useNavigate()
  const feed = useVideoFeed({ type: 2, order: 'time' }, 20)
  const sentinelRef = useInfiniteScroll(feed.loadMore, feed.hasMore && !feed.loading)
  const featured = feed.items[0]
  const rest = feed.items.slice(1)

  return (
    <div className="page page--short">
      <header className="topbar topbar--plain">
        <h1 className="topbar__title">短剧</h1>
        <button type="button" className="icon-btn icon-btn--soft" onClick={() => navigate('/search')} aria-label="搜索">
          <SearchIcon size={19} />
        </button>
      </header>

      {featured ? (
        <button type="button" className="short-hero" onClick={() => navigate(`/detail/${featured.id}`)}>
          <SafeImage src={featured.pic || featured.v_pic || featured.spic || featured.v_spic || ''} alt="" />
          <span className="short-hero__shade" />
          <span className="short-hero__play">
            <PlayIcon size={14} />
            热播短剧
          </span>
          <span className="short-hero__info">
            <strong>{featured.name}</strong>
            <em>{subtitleOf(featured) || '一集入坑，越看越上头'}</em>
          </span>
        </button>
      ) : null}

      <section className="section">
        <SectionHeader title="短剧热播" />
        {feed.loading && !feed.items.length ? <PosterSkeleton count={4} /> : null}
        <div className="grid grid--2">
          {rest.map((item) => (
            <PosterCard key={item.id} video={item} />
          ))}
        </div>
      </section>

      <div ref={sentinelRef} className="sentinel">
        {feed.loading && feed.items.length ? '正在加载更多…' : null}
        {!feed.hasMore && feed.items.length ? '已经到底啦' : null}
      </div>
    </div>
  )
}
