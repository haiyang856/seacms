import { useEffect, useRef, useState } from 'react'
import { apiPost } from '../api/client'
import PosterCard from '../components/PosterCard'
import { BackIcon, SendIcon, SparkleIcon } from '../components/Icons'

const SUGGESTIONS = [
  '推荐几部高分悬疑片',
  '适合周末放松的喜剧',
  '最近口碑好的国产剧'
]

const WELCOME = '你好，我是 AI 观影助手。告诉我你想看的类型、心情或场景，我来从片库里帮你挑。'

export default function Ai() {
  const [messages, setMessages] = useState([{ role: 'assistant', text: WELCOME }])
  const [input, setInput] = useState('')
  const [sending, setSending] = useState(false)
  const endRef = useRef(null)

  useEffect(() => {
    if (endRef.current) endRef.current.scrollIntoView({ block: 'end' })
  }, [messages, sending])

  const send = async (text) => {
    const content = (text || input).trim()
    if (!content || sending) return

    const history = messages
      .filter((item) => item.text)
      .slice(-6)
      .map((item) => ({ role: item.role, content: item.text }))

    setMessages((prev) => [...prev, { role: 'user', text: content }])
    setInput('')
    setSending(true)

    try {
      const data = await apiPost('ai', {
        message: content,
        history: JSON.stringify(history)
      })
      setMessages((prev) => [
        ...prev,
        { role: 'assistant', text: data.reply || '为你找到以下影片。', movies: data.movies || [] }
      ])
    } catch (err) {
      setMessages((prev) => [
        ...prev,
        { role: 'assistant', text: err && err.message ? err.message : 'AI 服务暂不可用，请稍后再试。' }
      ])
    } finally {
      setSending(false)
    }
  }

  return (
    <div className="page page--ai">
      <header className="article-nav">
        <button type="button" className="icon-btn" onClick={() => window.history.back()} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <span>AI 搜索</span>
        <span style={{ width: 38 }} />
      </header>

      <div className="ai-chat">
        {messages.map((item, index) => (
          <div className={`ai-msg ai-msg--${item.role}`} key={index}>
            {item.role === 'assistant' ? (
              <span className="ai-msg__avatar">
                <SparkleIcon size={14} />
              </span>
            ) : null}
            <div className="ai-msg__body">
              <div className="ai-bubble">{item.text}</div>
              {item.movies && item.movies.length ? (
                <div className="grid ai-movies">
                  {item.movies.map((movie) => (
                    <div key={movie.id} className="ai-movie">
                      <PosterCard video={movie} showSub={false} />
                      {movie.reason ? <p className="ai-movie__reason">{movie.reason}</p> : null}
                    </div>
                  ))}
                </div>
              ) : null}
            </div>
          </div>
        ))}
        {sending ? (
          <div className="ai-msg ai-msg--assistant">
            <span className="ai-msg__avatar">
              <SparkleIcon size={14} />
            </span>
            <div className="ai-bubble ai-bubble--typing">正在为你挑选影片…</div>
          </div>
        ) : null}
        <div ref={endRef} />
      </div>

      <div className="ai-composer">
        {messages.length <= 1 ? (
          <div className="ai-suggest">
            {SUGGESTIONS.map((text) => (
              <button type="button" key={text} onClick={() => send(text)} disabled={sending}>
                {text}
              </button>
            ))}
          </div>
        ) : null}
        <form
          className="ai-input"
          onSubmit={(event) => {
            event.preventDefault()
            send()
          }}
        >
          <input
            value={input}
            onChange={(event) => setInput(event.target.value)}
            placeholder="描述你想看的影片…"
            maxLength={300}
          />
          <button type="submit" className="ai-input__send" disabled={sending || !input.trim()} aria-label="发送">
            <SendIcon size={18} />
          </button>
        </form>
      </div>
    </div>
  )
}
