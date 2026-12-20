import React, { useEffect, useRef, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { isPinyinKeyword, normalizePinyinKeyword, pinyinSearch } from '../api/client'
import { useApp } from '../context/AppContext'
import useVideoFeed from '../hooks/useVideoFeed'
import PosterCard from '../components/PosterCard'
import RemotePairing from '../components/RemotePairing'
import Icon from '../components/Icon'
import { EmptyState, ErrorState } from '../components/States'
import { focusByKey, setPendingFocus } from '../utils/focus'

const BOTTOM_KEYS = ['key-space', 'key-backspace', 'key-clear']

const rows = [
  ['Q', 'W', 'E', 'R', 'T', 'Y', 'U', 'I', 'O', 'P'],
  ['A', 'S', 'D', 'F', 'G', 'H', 'J', 'K', 'L'],
  ['Z', 'X', 'C', 'V', 'B', 'N', 'M']
]

export default function Search() {
  const [params, setParams] = useSearchParams()
  const initial = params.get('q') || ''
  const [value, setValue] = useState(initial)
  const [keyword, setKeyword] = useState(initial)
  const [remoteOpen, setRemoteOpen] = useState(false)
  const { site, searches, addSearch, clearSearches, showToast } = useApp()
  const pinyinMode = !!keyword && isPinyinKeyword(keyword)
  const searchKeyword = pinyinMode ? normalizePinyinKeyword(keyword) : keyword
  const hot = useVideoFeed({ order: 'hit' }, 12, !keyword)
  const results = useVideoFeed({ keyword: searchKeyword, order: 'hit' }, 30, !!keyword, pinyinMode ? pinyinSearch : null)
  const inputRef = useRef(null)
  const remotePairRef = useRef(null)
  const navigate = useNavigate()

  useEffect(() => {
    const next = params.get('q') || ''
    setKeyword(next)
    setValue(next)
  }, [params])

  const submit = (word = value, focusKey = '') => {
    const next = String(word).trim().slice(0, 40)
    if (!next) { showToast('请输入片名、演员、导演或拼音'); inputRef.current?.focus(); return }
    setValue(next)
    setKeyword(next)
    addSearch(next)
    setPendingFocus(focusKey || document.activeElement?.dataset?.focusKey || 'search-input')
    setParams({ q: next })
  }

  const clear = () => {
    setValue('')
    setKeyword('')
    setParams({})
    setPendingFocus('search-input')
    requestAnimationFrame(() => inputRef.current?.focus({ preventScroll: true }))
  }

  const append = (key) => {
    const input = inputRef.current
    const start = input?.selectionStart ?? value.length
    const end = input?.selectionEnd ?? value.length
    const next = `${value.slice(0, start)}${key === ' ' ? ' ' : key}${value.slice(end)}`.slice(0, 40)
    setValue(next)
    requestAnimationFrame(() => {
      // 保留屏幕字母键焦点，遥控器可连续输入；仅同步输入框光标位置。
      const pos = Math.min(start + key.length, next.length)
      try { input?.setSelectionRange(pos, pos) } catch (error) { /* 输入框未聚焦时忽略 */ }
    })
  }

  useEffect(() => {
    const onBottomKey = (event) => {
      if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return
      const active = document.activeElement?.dataset?.focusKey
      const index = BOTTOM_KEYS.indexOf(active)
      if (index < 0) return
      const next = index + (event.key === 'ArrowRight' ? 1 : -1)
      if (next < 0 || next >= BOTTOM_KEYS.length) return
      event.preventDefault()
      event.stopPropagation()
      focusByKey(BOTTOM_KEYS[next])
    }
    document.addEventListener('keydown', onBottomKey, true)
    return () => document.removeEventListener('keydown', onBottomKey, true)
  }, [])

  const receiveRemote = (command) => {
    if (command?.type !== 'search') return
    const next = String(command.payload?.text || command.keyword || '').slice(0, 40)
    if (!next) return
    setRemoteOpen(false)
    submit(next, 'search-submit')
  }

  const configuredWords = (site?.hot_keywords || []).map((item) => typeof item === 'string' ? item : item.keyword).filter(Boolean)
  // 后台未配置热搜词时，用真实热播影片补足热门搜索榜单。
  const hotWords = (configuredWords.length ? configuredWords : hot.items.map((movie) => movie.title)).slice(0, 12)
  const suggestions = hot.items.slice(0, 8)

  return <div className="search-page">
    <aside className="search-console" aria-label="搜索输入区">
      <div className="search-console-head">
        <span className="eyebrow">FIND A STORY</span>
        <h1>搜索影片</h1>
        <p>中文 / 全拼 / 首字母</p>
      </div>
      <button className="remote-entry remote-entry--top focusable" type="button" onClick={() => setRemoteOpen(true)} data-focus-key="search-remote">
        <span className="remote-entry-icon"><Icon name="grid" size={23} /></span>
        <span><strong>手机扫码输入</strong><small>用手机输入中文，发送到电视</small></span>
        <Icon name="right" size={18} />
      </button>
      <form className="search-box" onSubmit={(event) => { event.preventDefault(); submit() }} role="search">
        <span className="search-icon"><SearchGlyph /></span>
        <label className="sr-only" htmlFor="search-input">搜索影片、演员、导演、全拼或首字母</label>
        <input ref={inputRef} id="search-input" className="focusable" type="search" autoComplete="off" placeholder="输入片名、演员或导演" value={value} onChange={(event) => setValue(event.target.value)} data-focus-key="search-input" />
        {value ? <button className="search-clear focusable" type="button" onClick={clear} data-focus-key="search-clear" aria-label="清空搜索">×</button> : null}
      </form>
      <button className="search-submit focusable" type="button" onClick={() => submit()} data-focus-key="search-submit"><Icon name="search" size={19} />搜索</button>

      <div className="search-keyboard" aria-label="屏幕拼音键盘">
        {rows.map((row, rowIndex) => <div className="keyboard-row" key={rowIndex}>
          {row.map((key) => <button className="key focusable" type="button" key={key} onClick={() => append(key)} data-focus-key={`key-${key}`}>{key}</button>)}
        </div>)}
        <div className="keyboard-row keyboard-bottom">
          <button className="key key-action key-space focusable" type="button" onClick={() => append(' ')} data-focus-key="key-space" aria-label="空格"><Icon name="space" size={18} /><span>空格</span></button>
          <button className="key key-action focusable" type="button" onClick={() => setValue((prev) => prev.slice(0, -1))} data-focus-key="key-backspace" aria-label="回退"><Icon name="backspace" size={18} /><span>回退</span></button>
          <button className="key key-action focusable" type="button" onClick={clear} data-focus-key="key-clear" aria-label="清空"><Icon name="trash" size={18} /><span>清空</span></button>
        </div>
      </div>

    </aside>

    <section className="search-content" aria-live="polite">
      {keyword ? <>
        <div className="search-content-head">
          <div><span className="eyebrow">SEARCH RESULTS</span><h2>“{keyword}”</h2></div>
          <div className="results-mode">{pinyinMode ? <span className="search-mode-badge">拼音 / 首字母</span> : null}{results.loading ? <span className="muted">搜索中…</span> : null}</div>
        </div>
        <div className="results-summary">共找到 <strong>{results.total || 0}</strong> 部相关影片</div>
        {results.loading && !results.items.length ? <div className="video-grid search-result-grid">{Array.from({ length: 12 }, (_, i) => <div className="poster-skeleton" key={i}><span className="skeleton-image" /></div>)}</div> : null}
        {results.items.length ? <div className="video-grid search-result-grid">{results.items.map((video) => <PosterCard key={video.id} video={video} context="search" />)}</div> : null}
        {results.error && !results.items.length ? <ErrorState error={results.error} onRetry={results.reload} title="搜索服务暂时不可用" /> : null}
        {!results.error && !results.loading && !results.items.length ? <EmptyState title="暂时没有找到相关影片" description={pinyinMode ? '请检查拼音是否完整，或尝试输入中文片名；首字母可只输入每个字的声母。' : '可以尝试更短的关键词，或搜索演员、导演名字。'} actionLabel="浏览全部片库" onAction={() => navigate('/library')} /> : null}
        {results.hasMore ? <div className="load-more-wrap"><button className="btn btn-quiet focusable" type="button" onClick={results.loadMore}>{results.loadingMore ? '加载中…' : '加载更多搜索结果'}</button></div> : null}
      </> : <div className="search-discovery">
        <div className="search-content-head"><div><span className="eyebrow">TRENDING NOW</span><h2>热门搜索</h2></div><span className="discovery-note">发现大家都在看的故事</span></div>
        {hotWords.length ? <div className="hot-search-grid">
          {hotWords.map((word, index) => <button type="button" className="hot-search-item focusable" key={`${word}-${index}`} onClick={() => submit(word)} data-focus-key={`hot-${index}`}>
            <span className={`hot-search-rank${index < 3 ? ' is-top' : ''}`}>{String(index + 1).padStart(2, '0')}</span><span>{word}</span><Icon name="right" size={16} />
          </button>)}
        </div> : <div className="hot-search-empty">暂无热门搜索，可直接在上方输入片名、演员或导演。</div>}

        {searches.length ? <section className="search-suggestions recent-searches"><div className="search-block-head"><h2>最近搜索</h2><button className="text-button focusable" type="button" onClick={clearSearches} data-focus-key="clear-searches">清空记录</button></div><div className="chip-list">{searches.map((word, index) => <button type="button" className="search-chip focusable" key={word} onClick={() => submit(word)} data-focus-key={`recent-${index}`}>{word}</button>)}</div></section> : null}

        {suggestions.length ? <section className="search-suggestions trending-movies"><div className="search-block-head"><h2>大家都在搜</h2><button className="text-button" type="button" onClick={() => navigate('/rank')}>查看榜单</button></div><div className="trending-search-grid">{suggestions.map((movie, index) => <button type="button" className="trending-search-card focusable" key={movie.id} onClick={() => navigate(`/detail/${movie.id}`)} data-focus-key={`search-trend-${movie.id}`}>
          <span className="trending-search-index">{String(index + 1).padStart(2, '0')}</span><span className="trending-search-title">{movie.title}</span><span className="trending-search-meta">{movie.year || '未知年份'} · {movie.typeName || '影视'}</span>
        </button>)}</div></section> : null}
      </div>}
    </section>
    {remoteOpen ? <RemotePairing scope="search" continuous onPair={(pair) => { remotePairRef.current = pair }} onClose={() => { setRemoteOpen(false); remotePairRef.current = null; requestAnimationFrame(() => focusByKey('search-remote')) }} onCommand={receiveRemote} showToast={showToast} /> : null}
  </div>
}

function SearchGlyph() {
  return <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 4.2 4.2" /></svg>
}
