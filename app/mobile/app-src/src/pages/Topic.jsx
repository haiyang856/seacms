import { useParams } from 'react-router-dom'
import { apiGet } from '../api/client'
import { useRemote } from '../api/hooks'
import PosterCard from '../components/PosterCard'
import SafeImage from '../components/SafeImage'
import LoadState from '../components/LoadState'
import { BackIcon } from '../components/Icons'

export default function Topic() {
  const { id } = useParams()
  const { data, loading, error, reload } = useRemote(
    () => apiGet('topicdetail', { id }, { cache: 120 }),
    [id]
  )
  const topic = data && data.topic
  const list = (data && data.list) || []

  return (
    <div className="page page--topic">
      <header className="article-nav">
        <button type="button" className="icon-btn" onClick={() => window.history.back()} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <span>专题</span>
        <span style={{ width: 38 }} />
      </header>

      <LoadState loading={loading} error={error} empty={!data} onRetry={reload}>
        {topic ? (
          <>
            <section className="topic-hero">
              {topic.pic || topic.spic ? (
                <SafeImage className="topic-hero__bg" src={topic.pic || topic.spic} alt="" />
              ) : null}
              <span className="topic-hero__shade" />
              <div className="topic-hero__body">
                <span className="topic-hero__eyebrow">TOPIC 专题</span>
                <h1>{topic.name}</h1>
                {topic.des ? <p>{topic.des}</p> : null}
              </div>
            </section>

            <section className="section">
              {topic.content && list.length ? (
                <div
                  className="topic-intro topic-intro--panel"
                  dangerouslySetInnerHTML={{ __html: topic.content }}
                />
              ) : null}
              <div className="topic-section-head">
                <h2>专题影片</h2>
                {data.total > 0 ? <span>共 {data.total} 部</span> : null}
              </div>
              {list.length ? (
                <div className="grid grid--3">
                  {list.map((video) => (
                    <PosterCard key={video.id} video={video} badge={video.note || ''} returnToken={`topic-${id}-${video.id}`} />
                  ))}
                </div>
              ) : topic.content ? (
                <div className="topic-intro" dangerouslySetInnerHTML={{ __html: topic.content }} />
              ) : (
                <p className="muted">该专题暂未收录影片</p>
              )}
            </section>
          </>
        ) : null}
      </LoadState>
    </div>
  )
}
