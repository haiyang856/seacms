import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { apiGet } from '../api/client'
import { useInfiniteScroll, useRemote, useVideoFeed } from '../api/hooks'
import PosterCard from '../components/PosterCard'
import { PosterSkeleton } from '../components/Skeleton'
import { BackIcon, SearchIcon } from '../components/Icons'
import { addSearchHistory, clearSearchHistory, getSearchHistory } from '../utils/storage'

function SearchResults({ keyword }) {
  const feed = useVideoFeed({ keyword, order: 'hit' }, 24)
  const sentinelRef = useInfiniteScroll(feed.loadMore, feed.hasMore && !feed.loading)
  return (
    <>
      {feed.loading && !feed.items.length ? <PosterSkeleton count={9} /> : null}
      {!feed.loading && !feed.items.length ? <p className="state">没有找到与「{keyword}」相关的影片</p> : null}
      {feed.items.length ? (
        <div className="grid grid--3">
          {feed.items.map((item) => (
            <PosterCard key={item.id} video={item} />
          ))}
        </div>
      ) : null}
      <div ref={sentinelRef} className="sentinel">
        {feed.loading && feed.items.length ? '正在加载更多…' : null}
        {!feed.hasMore && feed.items.length ? '已经到底啦' : null}
      </div>
    </>
  )
}

export default function Search() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const initial = params.get('q') || ''
  const [value, setValue] = useState(initial)
  const [keyword, setKeyword] = useState(initial)
  const [history, setHistory] = useState(() => getSearchHistory())
  const { data: site } = useRemote(() => apiGet('siteinfo', {}, { cache: 300 }), [])
  const { data: hotVideos } = useRemote(
    () => apiGet('videolist', { order: 'hit', pagesize: 8 }, { cache: 120 }),
    []
  )

  useEffect(() => {
    const q = params.get('q') || ''
    setKeyword(q)
    setValue(q)
  }, [params])

  const submit = (word) => {
    const next = String(word === undefined ? value : word).trim()
    if (!next) return
    addSearchHistory(next)
    setHistory(getSearchHistory())
    setKeyword(next)
    setValue(next)
    setParams({ q: next })
  }

  const hot = (site && site.hot_keywords) || []
  const hotWords = hot.length
    ? hot.map((item) => item.keyword)
    : ((hotVideos && hotVideos.list) || []).map((item) => item.name)

  return (
    <div className="page page--search">
      <header className="search-bar">
        <button type="button" className="icon-btn icon-btn--ghost" onClick={() => navigate(-1)} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <div className="search-input">
          <SearchIcon size={16} />
          <input
            type="search"
            value={value}
            placeholder="搜索影片、演员、导演"
            enterKeyHint="search"
            onChange={(event) => setValue(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.preventDefault()
                submit()
              }
            }}
          />
          {value ? (
            <button
              type="button"
              className="search-input__clear"
              onClick={() => {
                setValue('')
                setKeyword('')
                setParams({})
              }}
              aria-label="清空"
            >
              ×
            </button>
          ) : null}
        </div>
        <button type="button" className="search-bar__submit" onClick={() => submit()}>
          搜索
        </button>
      </header>

      {!keyword ? (
        <div className="search-panels">
          {history.length ? (
            <section className="section section--tight">
              <div className="tag-head">
                <h2>搜索历史</h2>
                <button
                  type="button"
                  onClick={() => {
                    clearSearchHistory()
                    setHistory([])
                  }}
                >
                  清空
                </button>
              </div>
              <div className="chip-wrap">
                {history.map((word) => (
                  <button key={word} type="button" className="chip chip--tag" onClick={() => submit(word)}>
                    {word}
                  </button>
                ))}
              </div>
            </section>
          ) : null}

          {hotWords.length ? (
            <section className="section section--tight">
              <div className="tag-head">
                <h2>热门搜索</h2>
              </div>
              <div className="chip-wrap">
                {hotWords.map((word, index) => (
                  <button
                    key={`${word}-${index}`}
                    type="button"
                    className={`chip chip--tag${index < 3 ? ' is-hot' : ''}`}
                    onClick={() => submit(word)}
                  >
                    {word}
                  </button>
                ))}
              </div>
            </section>
          ) : null}

          <p className="search-tip">输入片名、演员或导演，找到你想看的影片</p>
        </div>
      ) : (
        <section className="section section--tight">
          <p className="search-count">
            搜索「{keyword}」
          </p>
          <SearchResults keyword={keyword} />
        </section>
      )}
    </div>
  )
}
