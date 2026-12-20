import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { apiGet } from '../api/client'
import { useInfiniteScroll, useRemote, useVideoFeed } from '../api/hooks'
import Chips from '../components/Chips'
import CatCard from '../components/CatCard'
import PosterCard from '../components/PosterCard'
import SectionHeader from '../components/SectionHeader'
import { PosterSkeleton } from '../components/Skeleton'
import {
  ChevronRight,
  ClockIcon,
  CloseIcon,
  FilmIcon,
  FilterIcon,
  FireIcon,
  GridIcon,
  KidIcon,
  MicIcon,
  SearchIcon,
  StarIcon,
  TvIcon
} from '../components/Icons'
import { posterUrl } from '../utils/format'

const ORDER_ITEMS = [
  { value: 'time', label: '最新', icon: <ClockIcon size={14} /> },
  { value: 'hit', label: '最热', icon: <FireIcon size={14} /> },
  { value: 'score', label: '高分', icon: <StarIcon size={13} /> }
]

function typeIcon(name) {
  if (/(电影|片)/.test(name)) return <FilmIcon size={15} />
  if (/(电视剧|连续剧|剧)/.test(name)) return <TvIcon size={15} />
  if (/(动漫|动画|少儿|儿童)/.test(name)) return <KidIcon size={15} />
  if (/(综艺|真人秀|脱口秀)/.test(name)) return <MicIcon size={15} />
  return <GridIcon size={15} />
}

const normalizeOrder = (value) => (ORDER_ITEMS.some((item) => item.value === value) ? value : 'time')

export default function Channel() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const initialType = Number(params.get('type') || 0)
  const initialOrder = normalizeOrder(params.get('order'))
  const [type, setType] = useState(initialType)
  const [order, setOrder] = useState(initialOrder)
  const [area, setArea] = useState('')
  const [year, setYear] = useState('')
  const [lang, setLang] = useState('')
  const [jq, setJq] = useState('')
  const [state, setState] = useState('')
  const [sheetOpen, setSheetOpen] = useState(false)

  const { data: site } = useRemote(() => apiGet('siteinfo', {}, { cache: 300 }), [])
  const { data: filters } = useRemote(() => apiGet('filteroptions', {}, { cache: 300 }), [])
  const feed = useVideoFeed({ type, order, area, year, lang, jq, state }, 24)
  const sentinelRef = useInfiniteScroll(feed.loadMore, feed.hasMore && !feed.loading)

  useEffect(() => {
    setType(Number(params.get('type') || 0))
    setOrder(normalizeOrder(params.get('order')))
  }, [params])

  useEffect(() => {
    if (!sheetOpen) return undefined
    document.body.classList.add('no-scroll')
    return () => document.body.classList.remove('no-scroll')
  }, [sheetOpen])

  const types = useMemo(
    () => ((site && site.video_types) || []).filter((item) => !/(新闻|资讯|八卦)/.test(item.name)),
    [site]
  )
  const typeItems = [
    { value: 0, label: '全部', icon: <GridIcon size={15} /> },
    ...types.map((item) => ({ value: item.id, label: item.name, icon: typeIcon(item.name) }))
  ]

  const selectType = (value) => {
    setType(value)
    setParams(value ? { type: value, order } : { order })
  }

  const head = useMemo(() => feed.items.slice(0, 9), [feed.items])
  const rest = useMemo(() => feed.items.slice(9), [feed.items])
  const showRank = feed.items.length > 9

  return (
    <div className="page page--channel">
      <header className="topbar">
        <div className="topbar__scroll">
          <Chips items={typeItems} value={type} onChange={selectType} />
        </div>
        <button type="button" className="icon-btn icon-btn--soft" onClick={() => navigate('/search')} aria-label="搜索">
          <SearchIcon size={19} />
        </button>
      </header>

      <div className="filterbar">
        <Chips
          items={ORDER_ITEMS}
          value={order}
          onChange={(value) => setOrder(value)}
          className="chips--sm"
        />
        <button type="button" className="filter-btn" onClick={() => setSheetOpen(true)}>
          <FilterIcon size={15} />
          筛选
          {area || year || lang || jq || state ? <i className="filter-btn__dot" /> : null}
        </button>
      </div>

      <section className="section section--tight">
        <SectionHeader title="你的今日热播影片" more="更多" onMore={() => navigate('/rank')} />
        {feed.loading && !feed.items.length ? <PosterSkeleton count={9} /> : null}
        {head.length ? (
          <div className="grid grid--3">
            {head.map((item) => (
              <PosterCard key={item.id} video={item} returnToken={`channel-head-${item.id}`} />
            ))}
          </div>
        ) : null}
      </section>

      {showRank ? (
        <>
          <section className="section">
            <SectionHeader title="分类片库" />
            <div className="cat-row">
              <CatCard
                label="全部"
                fallbackCover={head[0] ? posterUrl(head[0]) : ''}
                onOpen={() => selectType(0)}
              />
              {types.slice(0, 4).map((item) => (
                <CatCard
                  key={item.id}
                  label={item.name}
                  typeId={item.id}
                  fallbackCover={
                    head.find((video) => String(video.type_id) === String(item.id))
                      ? posterUrl(head.find((video) => String(video.type_id) === String(item.id)))
                      : ''
                  }
                  onOpen={() => selectType(item.id)}
                />
              ))}
            </div>
          </section>

          <section className="section">
            <button type="button" className="rank-entry" onClick={() => navigate('/rank')}>
              <div>
                <span className="rank-entry__eyebrow">TOP LIST</span>
                <strong>{types.find((item) => String(item.id) === String(type))?.name || '全网'}热播榜</strong>
              </div>
              <span className="rank-entry__action">
                查看
                <ChevronRight size={14} />
              </span>
            </button>
          </section>

          <section className="section section--tight">
            <SectionHeader title="更多影片" />
            <div className="grid grid--3">
              {rest.map((item) => (
                <PosterCard key={item.id} video={item} returnToken={`channel-more-${item.id}`} />
              ))}
            </div>
          </section>
        </>
      ) : null}

      {!feed.loading && !feed.items.length ? <p className="state">没有找到符合条件的影片</p> : null}
      {feed.loading && feed.items.length ? (
        <div className="section section--tight">
          <PosterSkeleton count={6} />
        </div>
      ) : null}
      <div ref={sentinelRef} className="sentinel">
        {feed.loading && feed.items.length ? '正在加载更多…' : null}
        {!feed.hasMore && feed.items.length ? '已经到底啦' : null}
      </div>

      {sheetOpen ? (
        <div className="sheet" role="dialog" aria-label="筛选">
          <button type="button" className="sheet__mask" aria-label="关闭" onClick={() => setSheetOpen(false)} />
          <div className="sheet__panel">
            <header className="sheet__head">
              <h3>
                <FilterIcon size={16} />
                筛选
              </h3>
              <button type="button" className="icon-btn icon-btn--ghost" onClick={() => setSheetOpen(false)}>
                <CloseIcon size={18} />
              </button>
            </header>
            <div className="sheet__scroll">
              <div className="sheet__group">
                <h4>分类</h4>
                <div className="chip-wrap">
                  {typeItems.map((item) => (
                    <button
                      key={item.value}
                      type="button"
                      className={`chip chip--tag${String(type) === String(item.value) ? ' is-active' : ''}`}
                      onClick={() => selectType(item.value)}
                    >
                      {item.label}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__group">
                <h4>剧情</h4>
                <div className="chip-wrap">
                  {['', ...((filters && filters.jqs) || [])].map((item) => (
                    <button
                      key={item || 'all-jq'}
                      type="button"
                      className={`chip chip--tag${jq === item ? ' is-active' : ''}`}
                      onClick={() => setJq(item)}
                    >
                      {item || '全部'}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__group">
                <h4>地区</h4>
                <div className="chip-wrap">
                  {['', ...((filters && filters.areas) || [])].map((item) => (
                    <button
                      key={item || 'all-area'}
                      type="button"
                      className={`chip chip--tag${area === item ? ' is-active' : ''}`}
                      onClick={() => setArea(item)}
                    >
                      {item || '全部'}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__group">
                <h4>语言</h4>
                <div className="chip-wrap">
                  {['', ...((filters && filters.langs) || [])].map((item) => (
                    <button
                      key={item || 'all-lang'}
                      type="button"
                      className={`chip chip--tag${lang === item ? ' is-active' : ''}`}
                      onClick={() => setLang(item)}
                    >
                      {item || '全部'}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__group">
                <h4>年代</h4>
                <div className="chip-wrap">
                  {['', ...((filters && filters.years) || [])].map((item) => (
                    <button
                      key={item || 'all-year'}
                      type="button"
                      className={`chip chip--tag${year === item ? ' is-active' : ''}`}
                      onClick={() => setYear(item)}
                    >
                      {item || '全部'}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__group">
                <h4>状态</h4>
                <div className="chip-wrap">
                  {[
                    { value: '', label: '全部' },
                    { value: '1', label: '连载' },
                    { value: '0', label: '完结' }
                  ].map((item) => (
                    <button
                      key={item.value || 'all-state'}
                      type="button"
                      className={`chip chip--tag${state === item.value ? ' is-active' : ''}`}
                      onClick={() => setState(item.value)}
                    >
                      {item.label}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__group">
                <h4>排序</h4>
                <div className="chip-wrap">
                  {['time', 'hit', 'score'].map((item) => (
                    <button
                      key={item}
                      type="button"
                      className={`chip chip--tag${order === item ? ' is-active' : ''}`}
                      onClick={() => setOrder(item)}
                    >
                      {{ time: '最新', hit: '最热', score: '高分' }[item]}
                    </button>
                  ))}
                </div>
              </div>
              <div className="sheet__foot">
                <button
                  type="button"
                  className="btn btn--ghost"
                  onClick={() => {
                    setArea('')
                    setYear('')
                    setLang('')
                    setJq('')
                    setState('')
                    setOrder('time')
                  }}
                >
                  重置
                </button>
                <button type="button" className="btn btn--primary" onClick={() => setSheetOpen(false)}>
                  完成
                </button>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}
