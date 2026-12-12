import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { apiGet } from '../api/client'
import { useRemote } from '../api/hooks'
import Chips from '../components/Chips'
import SafeImage from '../components/SafeImage'
import SectionHeader from '../components/SectionHeader'
import { RowSkeleton } from '../components/Skeleton'
import { ClockIcon, FireIcon, StarIcon } from '../components/Icons'
import { hitText, scoreText, subtitleOf, yearText } from '../utils/format'

const TABS = [
  { value: 'hit', label: '热播榜', icon: <FireIcon size={13} /> },
  { value: 'score', label: '高分榜', icon: <StarIcon size={13} /> },
  { value: 'time', label: '新片榜', icon: <ClockIcon size={13} /> }
]

export default function Rank() {
  const navigate = useNavigate()
  const [tab, setTab] = useState('hit')
  const { data, loading } = useRemote(
    () => apiGet('videolist', { order: tab, pagesize: 30 }, { cache: 60 }),
    [tab]
  )
  const { data: topics } = useRemote(() => apiGet('topiclist', { pagesize: 6 }, { cache: 180 }), [])

  const list = (data && data.list) || []
  const top = list.slice(0, 3)
  const rows = list.slice(3)
  const topicList = (topics && topics.list) || []

  return (
    <div className="page page--rank">
      <header className="topbar topbar--plain">
        <div>
          <h1 className="topbar__title">榜单</h1>
          <p className="topbar__sub">榜单 · 专题</p>
        </div>
      </header>

      <div className="rank-tabs">
        <Chips items={TABS} value={tab} onChange={setTab} />
      </div>

      <section className="section section--tight">
        {loading && !list.length ? <RowSkeleton count={6} /> : null}
        {top.length ? (
          <div className="top3">
            {top.map((item, index) => (
              <button key={item.id} type="button" className="top3__item" onClick={() => navigate(`/detail/${item.id}`)}>
                <span className={`top3__no top3__no--${index + 1}`}>{index + 1}</span>
                <span className="top3__poster">
                  {item.pic ? <SafeImage src={item.pic} alt="" loading="lazy" /> : null}
                  <span className="top3__shade" />
                  <span className="top3__name">{item.name}</span>
                </span>
                <span className="top3__meta">
                  <em>{scoreText(item.score) ? `${scoreText(item.score)}分` : '暂无评分'}</em>
                  <i>{hitText(item.hit)}热度</i>
                </span>
              </button>
            ))}
          </div>
        ) : null}

        {rows.length ? (
          <div className="rank-list">
            {rows.map((item, index) => (
              <button key={item.id} type="button" className="rank-row" onClick={() => navigate(`/detail/${item.id}`)}>
                <span className="rank-row__no">{index + 4}</span>
                <span className="rank-row__poster">
                  {item.pic ? <SafeImage src={item.pic} alt="" loading="lazy" /> : null}
                </span>
                <span className="rank-row__main">
                  <strong>{item.name}</strong>
                  <em>{[yearText(item), subtitleOf(item)].filter(Boolean).join(' · ')}</em>
                </span>
                <span className="rank-row__score">
                  <StarIcon size={11} />
                  {scoreText(item.score) || '—'}
                </span>
              </button>
            ))}
          </div>
        ) : null}
      </section>

      {topicList.length ? (
        <section className="section">
          <SectionHeader title="精选专题" more="更多" onMore={() => navigate('/channel')} />
          <div className="topic-row">
            {topicList.map((topic) => (
              <Link
                key={topic.id}
                className={`topic-card${topic.pic ? ' has-img' : ''}`}
                to={`/topic/${topic.id}`}
              >
                {topic.pic ? <SafeImage src={topic.pic} alt="" loading="lazy" /> : null}
                <span className="topic-card__title">{topic.name}</span>
                <span className="topic-card__shade" />
              </Link>
            ))}
          </div>
        </section>
      ) : null}
    </div>
  )
}
