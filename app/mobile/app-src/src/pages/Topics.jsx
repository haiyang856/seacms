import { Link } from 'react-router-dom'
import { apiGet } from '../api/client'

import { useRemote } from '../api/hooks'
import LoadState from '../components/LoadState'
import SafeImage from '../components/SafeImage'
import { stripHtml } from '../utils/format'

export default function Topics() {
  const { data, loading, error, reload } = useRemote(
    () => apiGet('topiclist', { pagesize: 30 }, { cache: 120 }),
    []
  )
  const list = (data && data.list) || []

  return (
    <div className="page page--topics">
      <header className="topbar topbar--plain">
        <div>
          <h1 className="topbar__title">专题</h1>
          <p className="topbar__sub">精选片单 · 主题合辑</p>
        </div>
      </header>

      <LoadState loading={loading} error={error} empty={!list.length} emptyText="暂无专题" onRetry={reload}>
        <div className="topic-list">
          {list.map((topic) => (
            <Link
              className="topic-item"
              key={topic.id}
              to={`/topic/${topic.id}`}
            >
              <span className="topic-item__pic">
                {topic.pic || topic.spic ? (
                  <SafeImage src={topic.pic || topic.spic} alt={topic.name} loading="lazy" />
                ) : (
                  <span className="topic-item__fallback" />
                )}
                <span className="topic-item__shade" />
              </span>
              <span className="topic-item__body">
                <strong>{topic.name}</strong>
                {topic.des ? <em>{stripHtml(topic.des)}</em> : null}
              </span>
            </Link>
          ))}
        </div>
      </LoadState>
    </div>
  )
}
