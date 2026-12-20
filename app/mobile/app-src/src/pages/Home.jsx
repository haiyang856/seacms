import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { apiGet } from '../api/client'
import { useRemote, useVideoFeed } from '../api/hooks'
import SectionHeader from '../components/SectionHeader'
import Chips from '../components/Chips'
import CatCard from '../components/CatCard'
import PosterCard from '../components/PosterCard'
import SafeImage from '../components/SafeImage'
import { PosterSkeleton } from '../components/Skeleton'
import { FilmIcon, KidIcon, SparkleIcon, PlayIcon, SearchIcon, TopicIcon, TvIcon } from '../components/Icons'
import { getHistory, historyLabel, historyPlayLink, historyProgress } from '../utils/storage'
import { posterUrl, scoreText } from '../utils/format'

const CHIPS = [
  { value: 'featured', label: '精选', icon: <SparkleIcon size={13} /> },
  { value: 'movie', label: '电影', icon: <FilmIcon size={13} /> },
  { value: 'tv', label: '电视剧', icon: <TvIcon size={13} /> },
  { value: 'variety', label: '综艺', icon: <TopicIcon size={13} /> },
  { value: 'anime', label: '动漫', icon: <KidIcon size={13} /> }
]

const CHIP_MATCHERS = {
  movie: /电影/,
  tv: /电视剧|连续剧|剧集/,
  variety: /综艺/,
  anime: /动漫|动画/
}

function feedParams(chip, typeIds) {
  if (chip !== 'featured') {
    const type = typeIds[chip]
    if (type) return { type, order: 'hit' }
  }
  return { order: 'hit' }
}

export default function Home() {
  const navigate = useNavigate()
  const [chip, setChip] = useState('featured')
  const [heroIndex, setHeroIndex] = useState(0)
  const [history] = useState(() => getHistory())
  const touchStart = useRef(null)

  const { data: home, loading } = useRemote(() => apiGet('home', {}, { cache: 60 }), [])
  const { data: site } = useRemote(() => apiGet('siteinfo', {}, { cache: 300 }), [])
  const typeIds = useMemo(() => {
    const types = (site && site.video_types) || []
    const result = {}
    Object.entries(CHIP_MATCHERS).forEach(([key, matcher]) => {
      const matched = types.find((type) => matcher.test(String(type.name || '')))
      if (matched) result[key] = matched.id
    })
    return result
  }, [site])
  const { items: feedItems, loading: feedLoading } = useVideoFeed(feedParams(chip, typeIds), 9)
  const activeChip = CHIPS.find((item) => item.value === chip) || CHIPS[0]

  const heroList = useMemo(() => {
    if (!home) return []
    const recommend = (home.recommend_videos && home.recommend_videos.list) || []
    const hot = (home.hot_videos && home.hot_videos.list) || []
    const latest = (home.new_videos && home.new_videos.list) || []
    const merged = [...recommend, ...hot, ...latest].filter((item) => item && item.pic)
    const unique = []
    const seen = new Set()
    merged.forEach((item) => {
      if (seen.has(String(item.id))) return
      seen.add(String(item.id))
      unique.push(item)
    })
    return unique.slice(0, 5)
  }, [home])

  const hotList = (home && home.hot_videos && home.hot_videos.list) || []
  const newList = (home && home.new_videos && home.new_videos.list) || []

  const topTypes = useMemo(
    () => ((site && site.video_types) || []).filter((type) => !/(新闻|资讯|八卦)/.test(type.name)).slice(0, 4),
    [site]
  )

  useEffect(() => {
    if (heroList.length <= 1) return undefined
    const timer = setInterval(() => {
      setHeroIndex((index) => (index + 1) % heroList.length)
    }, 5200)
    return () => clearInterval(timer)
  }, [heroList.length])

  useEffect(() => {
    if (heroIndex >= heroList.length) setHeroIndex(0)
  }, [heroIndex, heroList.length])

  const hero = heroList[heroIndex] || null

  const pickTypeCover = (tid) => {
    const pool = [...heroList, ...hotList, ...newList]
    const hit = pool.find((item) => String(item.type_id) === String(tid) && (item.pic || item.v_pic))
    return hit ? posterUrl(hit) : ''
  }

  const handleTouchStart = (event) => {
    const touch = event.touches[0]
    touchStart.current = { x: touch.clientX, y: touch.clientY }
  }

  const handleTouchEnd = (event) => {
    const start = touchStart.current
    touchStart.current = null
    if (!start || heroList.length <= 1) return
    const touch = event.changedTouches[0]
    const dx = touch.clientX - start.x
    const dy = touch.clientY - start.y
    if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy)) return
    setHeroIndex((index) => (index + (dx < 0 ? 1 : -1) + heroList.length) % heroList.length)
  }

  return (
    <div className="page page--home">
      <section className="hero" onTouchStart={handleTouchStart} onTouchEnd={handleTouchEnd}>
        {hero ? (
          <div className="hero__media">
            {heroList.map((item, index) => (
              <SafeImage
                key={item.id}
                className={`hero__img${index === heroIndex ? ' is-active' : ''}`}
                src={item.pic || item.v_pic || item.spic || item.v_spic || ''}
                alt={item.name}
                loading={index === 0 ? 'eager' : 'lazy'}
              />
            ))}
          </div>
        ) : (
          <div className="hero__media hero__media--fallback" />
        )}
        <div className="hero__shade" />
        <div className="hero__top">
          <h1 className="hero__title">首页</h1>
          <div className="hero__actions">
            <button type="button" className="icon-btn icon-btn--ai" onClick={() => navigate('/ai')} aria-label="AI 搜索">
              <SparkleIcon size={20} />
            </button>
            <button type="button" className="icon-btn" onClick={() => navigate('/search')} aria-label="搜索">
              <SearchIcon size={20} />
            </button>
          </div>
        </div>
        {hero ? (
          <div className="hero__meta">
            <p className="hero__desc">
              {hero.nickname ||
                [hero.year, hero.area, hero.note].filter(Boolean).join(' · ') ||
                hero.name}
            </p>
            <button type="button" className="hero__play" data-video-id={hero.id} data-return-token="home-hero" onClick={() => navigate(`/detail/${hero.id}`)}>
              <PlayIcon size={12} />
              立即观看
            </button>
          </div>
        ) : null}
        {heroList.length > 1 ? (
          <div className="hero__dots">
            {heroList.map((item, index) => (
              <button
                key={item.id}
                type="button"
                aria-label={`第${index + 1}张`}
                className={index === heroIndex ? 'is-active' : ''}
                onClick={() => setHeroIndex(index)}
              />
            ))}
          </div>
        ) : null}
      </section>

      <div className="home-chips">
        <Chips items={CHIPS} value={chip} onChange={setChip} />
      </div>

      <section className="section home-feed">
        <SectionHeader
          title={`${activeChip.label}推荐`}
          more="更多"
          onMore={() => navigate(typeIds[chip] ? `/channel?type=${typeIds[chip]}&order=hit` : '/channel?order=hit')}
        />
        {feedLoading && !feedItems.length ? <PosterSkeleton count={9} /> : null}
        {!feedLoading && !feedItems.length ? <p className="muted">暂无内容</p> : null}
        {feedItems.length ? (
          <div className="grid grid--3">
            {feedItems.map((item) => (
              <PosterCard key={item.id} video={item} returnToken={`home-feed-${item.id}`} />
            ))}
          </div>
        ) : null}
      </section>

      {history.length ? (
        <section className="section">
          <SectionHeader title="欢迎你回来续看" more="更多" onMore={() => navigate('/me')} />
          <div className="shelf">
            {history.map((item) => (
              <PosterCard
                key={item.id}
                video={item}
                variant="shelf"
                returnToken={`home-history-${item.id}`}
                showSub={false}
                badge={historyLabel(item)}
                progress={historyProgress(item)}
                to={historyPlayLink(item)}
              />
            ))}
          </div>
        </section>
      ) : null}

      <section className="section">
        <SectionHeader title="最近更新" more="更多" onMore={() => navigate('/channel?order=time')} />
        {loading && !newList.length ? (
          <PosterSkeleton count={9} />
        ) : (
          <div className="grid grid--3">
            {newList.slice(0, 9).map((item) => (
              <PosterCard key={item.id} video={item} returnToken={`home-new-${item.id}`} />
            ))}
          </div>
        )}
      </section>

      <section className="section">
        <SectionHeader title="分类片库" />
        <div className="cat-row">
          <CatCard label="全部" fallbackCover={hero ? posterUrl(hero) : ''} onOpen={() => navigate('/channel')} />
          {topTypes.map((type) => (
            <CatCard
              key={type.id}
              label={type.name}
              typeId={type.id}
              fallbackCover={pickTypeCover(type.id)}
              onOpen={() => navigate(`/channel?type=${type.id}`)}
            />
          ))}
        </div>
      </section>

      <section className="section">
        <div className="rank-card">
          <div className="rank-card__head">
            <span className="rank-card__eyebrow">TOP LIST</span>
            <h2>热播影片榜</h2>
            <button type="button" className="rank-card__more" onClick={() => navigate('/rank')}>
              查看完整榜单
            </button>
          </div>
          <div className="rank-shelf">
            {hotList.slice(0, 6).map((item, index) => (
              <button
                key={item.id}
                type="button"
                className="rank-shelf__item"
                data-video-id={item.id}
                data-return-token={`home-rank-${item.id}`}
                onClick={() => navigate(`/detail/${item.id}`)}
              >
                <span className="rank-shelf__no">{index + 1}</span>
                <span className="rank-shelf__poster">
                  {item.pic ? <SafeImage src={item.pic} alt="" loading="lazy" /> : null}
                </span>
                <span className="rank-shelf__name">{item.name}</span>
                <span className="rank-shelf__score">{scoreText(item.score) || '—'}</span>
              </button>
            ))}
          </div>
        </div>
      </section>
    </div>
  )
}
