import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { apiGet, formatTime, normalizeVideo } from '../api/client'
import { parsePlaySources, isHls, isNativeVideo, playableUrl } from '../utils/play'
import { useApp } from '../context/AppContext'
import useRemote from '../hooks/useRemote'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { focusByKey } from '../utils/focus'
import { PlayerPreAd } from '../components/Promotions'

export default function Player() {
  const { id, source: sourceParam, episode: episodeParam } = useParams()
  const sourceIndex = Math.max(0, Number(sourceParam) || 0)
  const episodeIndex = Math.max(0, Number(episodeParam) || 0)
  const navigate = useNavigate()
  const { history, saveProgress, settings, showToast, appConfig } = useApp()
  const { data, loading, error, reload } = useRemote(() => apiGet('videodetail', { id }, { cache: 30 }), [id])
  const video = useMemo(() => data ? normalizeVideo(data) : null, [data])
  const sources = useMemo(() => parsePlaySources(data?.playdata || data?.v_playdata), [data])
  const source = sources[sourceIndex] || sources[0] || null
  const episode = source?.episodes[Math.min(episodeIndex, Math.max(0, (source?.episodes.length || 1) - 1))] || null
  const url = episode ? playableUrl(episode.url) : ''

  const shellRef = useRef(null)
  const videoRef = useRef(null)
  const hlsRef = useRef(null)
  const lastSaveRef = useRef(0)
  const endedRef = useRef(false)
  const resumeRef = useRef(0)
  const [ready, setReady] = useState(false)
  const [playing, setPlaying] = useState(false)
  const [playerError, setPlayerError] = useState('')
  const [currentTime, setCurrentTime] = useState(0)
  const [duration, setDuration] = useState(0)
  const [volume, setVolume] = useState(1)
  const [muted, setMuted] = useState(false)
  const [speed, setSpeed] = useState(1)
  const [showEpisodes, setShowEpisodes] = useState(false)
  const [idle, setIdle] = useState(false)
  const [attempt, setAttempt] = useState(0)
  const playAd = appConfig?.ads?.player_pre || null
  const adKey = `${id}:${sourceIndex}:${episodeIndex}:${playAd?.video || ''}`
  const [adFinishedKey, setAdFinishedKey] = useState('')
  const adVisible = !!playAd?.video && adFinishedKey !== adKey
  const idleTimer = useRef(0)
  const nextTimer = useRef(0)

  useEffect(() => {
    const saved = history[id]
    resumeRef.current = saved?.source === sourceIndex && saved?.episode === episodeIndex && saved.position > 5 && (!saved.duration || saved.position < saved.duration * .94) ? saved.position : 0
    endedRef.current = false
    setCurrentTime(resumeRef.current)
    setPlayerError('')
    setReady(false)
  }, [id, sourceIndex, episodeIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  const save = useCallback((force = false) => {
    const el = videoRef.current
    if (!el || !video || !episode || !Number.isFinite(el.currentTime) || el.currentTime < 1) return
    const now = Date.now()
    if (!force && now - lastSaveRef.current < 4500) return
    lastSaveRef.current = now
    saveProgress(video, {
      source: sourceIndex,
      episode: episodeIndex,
      episodeName: episode.name,
      position: el.currentTime,
      duration: Number.isFinite(el.duration) ? el.duration : 0,
      url: episode.url
    })
  }, [video, episode, sourceIndex, episodeIndex, saveProgress])

  const showControls = useCallback(() => {
    setIdle(false)
    window.clearTimeout(idleTimer.current)
    const el = videoRef.current
    if (el && !el.paused && !el.ended) {
      idleTimer.current = window.setTimeout(() => {
        if (!document.activeElement?.closest?.('.player-top, .player-bottom, .episode-drawer')) setIdle(true)
      }, 3400)
    }
  }, [])

  useEffect(() => {
    const el = videoRef.current
    if (!el || !url || adVisible) return undefined
    let cancelled = false
    setPlayerError('')
    setReady(false)
    const onLoaded = () => {
      setDuration(el.duration || 0)
      if (resumeRef.current > 0 && resumeRef.current < el.duration) el.currentTime = resumeRef.current
      el.playbackRate = speed
      setReady(true)
      el.play().catch(() => {})
    }
    const onTime = () => {
      setCurrentTime(el.currentTime || 0)
      if (el.duration) setDuration(el.duration)
      save()
    }
    const onSeeked = () => save(true)
    const onPlay = () => { setPlaying(true); showControls() }
    const onPause = () => { setPlaying(false); showControls(); save(true) }
    const onWaiting = () => setReady(false)
    const onPlaying = () => { setReady(true); setPlayerError('') }
    const onError = () => { if (!cancelled) { setReady(true); setPlayerError('当前线路无法播放，可切换其他线路或稍后重试。') } }
    const onEnded = () => {
      setPlaying(false)
      save(true)
      if (endedRef.current) return
      endedRef.current = true
      if (settings.autoplayNext && source && episodeIndex < source.episodes.length - 1) {
        showToast(`即将播放${source.episodes[episodeIndex + 1].name}`)
        window.clearTimeout(nextTimer.current)
        nextTimer.current = window.setTimeout(() => navigate(`/play/${id}/${sourceIndex}/${episodeIndex + 1}`), 1300)
      } else showToast('本集播放结束')
    }
    el.addEventListener('loadedmetadata', onLoaded)
    el.addEventListener('timeupdate', onTime)
    el.addEventListener('seeked', onSeeked)
    el.addEventListener('play', onPlay)
    el.addEventListener('pause', onPause)
    el.addEventListener('waiting', onWaiting)
    el.addEventListener('playing', onPlaying)
    el.addEventListener('canplay', onPlaying)
    el.addEventListener('error', onError)
    el.addEventListener('ended', onEnded)

    if (isHls(url) && !el.canPlayType('application/vnd.apple.mpegurl')) {
      import('hls.js').then(({ default: Hls }) => {
        if (cancelled || !Hls.isSupported()) { if (!cancelled) onError(); return }
        const hls = new Hls({ maxBufferLength: 30, enableWorker: true })
        hlsRef.current = hls
        hls.loadSource(url)
        hls.attachMedia(el)
        hls.on(Hls.Events.MANIFEST_PARSED, () => { setReady(true); el.play().catch(() => {}) })
        hls.on(Hls.Events.ERROR, (event, info) => { if (info?.fatal && !cancelled) setPlayerError('视频加载失败，可能是线路失效或跨域限制，请切换线路。') })
      }).catch(() => onError())
    } else {
      el.src = url
      el.load()
    }
    const onVisibility = () => { if (document.hidden) { el.pause(); save(true) } }
    document.addEventListener('visibilitychange', onVisibility)
    return () => {
      cancelled = true
      // 卸载阶段 videoRef 可能已被 React 置空，必须使用 effect 捕获的元素实例。
      if (video && episode && Number.isFinite(el.currentTime) && el.currentTime >= 1) {
        saveProgress(video, {
          source: sourceIndex,
          episode: episodeIndex,
          episodeName: episode.name,
          position: el.currentTime,
          duration: Number.isFinite(el.duration) ? el.duration : 0,
          url: episode.url
        })
      }
      window.clearTimeout(idleTimer.current)
      document.removeEventListener('visibilitychange', onVisibility)
      el.removeEventListener('loadedmetadata', onLoaded)
      el.removeEventListener('timeupdate', onTime)
      el.removeEventListener('seeked', onSeeked)
      el.removeEventListener('play', onPlay)
      el.removeEventListener('pause', onPause)
      el.removeEventListener('waiting', onWaiting)
      el.removeEventListener('playing', onPlaying)
      el.removeEventListener('canplay', onPlaying)
      el.removeEventListener('error', onError)
      el.removeEventListener('ended', onEnded)
      if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
      window.clearTimeout(nextTimer.current)
      el.pause()
      el.removeAttribute('src')
      el.load()
    }
  }, [url, attempt, adVisible]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const onKey = (event) => {
      if (showEpisodes || adVisible || document.querySelector('.modal-backdrop')) return
      const el = videoRef.current
      if (!el) return
      if (['AudioVolumeUp', 'VolumeUp'].includes(event.key)) { event.preventDefault(); el.volume = Math.min(1, el.volume + .1); showToast(`音量 ${Math.round(el.volume * 100)}%`); return }
      if (['AudioVolumeDown', 'VolumeDown'].includes(event.key)) { event.preventDefault(); el.volume = Math.max(0, el.volume - .1); showToast(`音量 ${Math.round(el.volume * 100)}%`); return }
      if (['AudioVolumeMute', 'VolumeMute'].includes(event.key)) { event.preventDefault(); el.muted = !el.muted; setMuted(el.muted); return }
      if (event.key === 'ArrowDown' && document.activeElement?.id === 'player-range') { event.preventDefault(); focusByKey('player-toggle'); return }
      if (event.key === 'ArrowUp' && document.activeElement?.closest?.('.player-controls')) { event.preventDefault(); focusByKey('player-range'); return }
      if (['ArrowLeft', 'ArrowRight'].includes(event.key) && document.activeElement?.id === 'player-range' && Number.isFinite(el.duration)) {
        event.preventDefault()
        el.currentTime = Math.max(0, Math.min(el.duration - 1, el.currentTime + (event.key === 'ArrowLeft' ? -10 : 10)))
        showControls()
      }
      if (event.key === ' ' && !['BUTTON', 'INPUT'].includes(document.activeElement?.tagName)) { event.preventDefault(); togglePlay() }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [showEpisodes, showControls, showToast, adVisible]) // eslint-disable-line react-hooks/exhaustive-deps

  const togglePlay = () => {
    const el = videoRef.current
    if (!el) return
    if (el.paused) el.play().catch(() => showToast('请再次按确认键开始播放'))
    else el.pause()
    showControls()
  }
  const seek = (value) => {
    const el = videoRef.current
    if (!el || !Number.isFinite(el.duration)) return
    el.currentTime = Number(value)
    setCurrentTime(el.currentTime)
  }
  const changeVolume = (delta) => {
    const el = videoRef.current
    if (!el) return
    el.volume = Math.max(0, Math.min(1, el.volume + delta))
    el.muted = false
    setVolume(el.volume)
    setMuted(false)
  }
  const toggleMute = () => {
    const el = videoRef.current
    if (!el) return
    el.muted = !el.muted
    setMuted(el.muted)
  }
  const cycleSpeed = () => {
    const speeds = [1, 1.25, 1.5, 2]
    const next = speeds[(speeds.indexOf(speed) + 1) % speeds.length]
    setSpeed(next)
    if (videoRef.current) videoRef.current.playbackRate = next
    showToast(`播放速度 ${next}×`)
  }
  const fullscreen = () => {
    if (!document.fullscreenElement) document.documentElement.requestFullscreen?.().catch(() => showToast('当前浏览器不支持全屏'))
    else document.exitFullscreen?.()
  }
  const retry = () => {
    setPlayerError('')
    if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
    setAttempt((value) => value + 1)
  }
  const goDetail = () => navigate(`/detail/${id}`)

  if (loading && !video) return <div className="player-loading-page"><span className="spinner" /><p>正在读取播放地址…</p></div>
  if (error || !video) return <div className="player-error player-error-static"><Icon name="film" size={42} /><h2>无法读取影片</h2><p>{error?.message || '影片不存在'}</p><div><button className="btn btn-primary focusable" onClick={reload}>重新加载</button><button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div>
  if (!sources.length || !episode) return <div className="player-error player-error-static"><Icon name="film" size={42} /><h2>暂无可播放地址</h2><p>该影片还没有添加播放数据，请返回详情选择其他影片。</p><div><button className="btn btn-primary focusable" onClick={goDetail}>返回详情</button></div></div>

  return <div ref={shellRef} className={`player-shell${idle ? ' is-idle' : ''}`} onMouseMove={showControls}>
    <video ref={videoRef} id="player-video" className="player-video" poster={video.pic} preload={adVisible ? 'none' : 'metadata'} playsInline webkit-playsinline="true" />
    <div className="player-shade" />
    <header className="player-top">
      <button className="icon-button player-back focusable" type="button" onClick={goDetail} data-focus-key="player-back" aria-label="返回详情"><Icon name="left" size={26} /></button>
      <div><h1>{video.title}</h1><p>{source.name} · {episode.name}{source.episodes.length > 1 ? ` · 第 ${episodeIndex + 1}/${source.episodes.length} 集` : ''} · 本机续播</p></div>
    </header>
    {!ready && !playerError ? <div className="player-loading"><span className="spinner" /></div> : null}
    {!playing && ready && !playerError ? <div className="player-center"><button className="big-play focusable" type="button" onClick={togglePlay} data-focus-key="player-big-play" aria-label="播放"><Icon name="play" size={38} /></button></div> : null}
    <div className="player-bottom">
      <div className="player-progress-row"><span className="player-time">{formatTime(currentTime)}</span><input id="player-range" className="player-range focusable" type="range" min="0" max={duration || 100} step="1" value={currentTime} style={{ '--progress': `${duration ? currentTime / duration * 100 : 0}%` }} onChange={(e) => seek(e.target.value)} data-focus-key="player-range" aria-label="播放进度" /><span className="player-time">{formatTime(duration)}</span></div>
      <div className="player-controls">
        <button className="player-control player-control-main focusable" type="button" onClick={togglePlay} data-focus-key="player-toggle" aria-label="暂停或播放"><Icon name={playing ? 'pause' : 'play'} size={25} /></button>
        {source.episodes.length > 1 ? <>
          <button className="player-control focusable" type="button" onClick={() => episodeIndex > 0 && navigate(`/play/${id}/${sourceIndex}/${episodeIndex - 1}`)} data-focus-key="player-prev" disabled={episodeIndex <= 0} aria-label="上一集"><Icon name="prev" /></button>
          <button className="player-control focusable" type="button" onClick={() => episodeIndex < source.episodes.length - 1 && navigate(`/play/${id}/${sourceIndex}/${episodeIndex + 1}`)} data-focus-key="player-next" disabled={episodeIndex >= source.episodes.length - 1} aria-label="下一集"><Icon name="next" /></button>
          <button className="player-control focusable" type="button" onClick={() => setShowEpisodes(true)} data-focus-key="player-episodes"><Icon name="list" /><span className="control-label">选集</span></button>
        </> : null}
        <button className="player-control focusable" type="button" onClick={toggleMute} data-focus-key="player-mute" aria-label="静音"><Icon name={muted || volume === 0 ? 'mute' : 'volume'} /></button>
        <button className="player-control focusable" type="button" onClick={cycleSpeed} data-focus-key="player-speed"><span id="player-speed">{speed.toFixed(2).replace(/0$/, '')}×</span></button>
        <span className="player-control-spacer" />
        <span className="player-hint">进度条聚焦时 ← → 快退 / 快进 · 空格暂停 · Esc 返回</span>
        {sources.length > 1 ? <select className="player-source-select focusable" value={sourceIndex} onChange={(e) => navigate(`/play/${id}/${Number(e.target.value)}/0`)} data-focus-key="player-source" aria-label="切换线路">{sources.map((item, index) => <option key={item.name} value={index}>{item.name}</option>)}</select> : null}
        <button className="player-control focusable" type="button" onClick={fullscreen} data-focus-key="player-fullscreen" aria-label="全屏"><Icon name="fullscreen" /></button>
      </div>
    </div>
    {playerError ? <div className="player-error"><Icon name="film" size={38} /><h2>暂时无法播放</h2><p>{playerError}</p><div><button className="btn btn-primary focusable" onClick={retry} data-focus-key="player-retry">重新加载</button>{sources.length > 1 ? <button className="btn btn-quiet focusable" onClick={() => navigate(`/play/${id}/${(sourceIndex + 1) % sources.length}/0`)}>切换下一线路</button> : null}<button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div> : null}
    {adVisible ? <PlayerPreAd ad={playAd} onClose={() => setAdFinishedKey(adKey)} /> : null}
    {showEpisodes ? <Modal title="选集" description={`${video.title} · ${source.name}`} onClose={() => setShowEpisodes(false)} drawer>
      <div className="source-tabs">{sources.map((item, index) => <button type="button" key={item.name} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => navigate(`/play/${id}/${index}/0`)} data-focus-key="player-modal-source">{item.name}</button>)}</div>
      <div className="episode-grid">{source.episodes.map((item, index) => <button type="button" className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} key={`${item.url}-${index}`} onClick={() => { setShowEpisodes(false); navigate(`/play/${id}/${sourceIndex}/${index}`) }} data-focus-key={`player-episode-${index}`}>{item.name}</button>)}</div>
    </Modal> : null}
  </div>
}
