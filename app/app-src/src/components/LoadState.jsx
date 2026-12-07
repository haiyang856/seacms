export default function LoadState({ loading, error, empty, emptyText = '暂无内容', onRetry, children }) {
  if (loading) {
    return (
      <div className="state">
        <span className="state__spinner" aria-hidden="true" />
        <p>加载中…</p>
      </div>
    )
  }
  if (error) {
    return (
      <div className="state">
        <p>{error.message || '加载失败'}</p>
        {onRetry ? (
          <button type="button" className="state__btn" onClick={onRetry}>
            重新加载
          </button>
        ) : null}
      </div>
    )
  }
  if (empty) {
    return (
      <div className="state">
        <p>{emptyText}</p>
      </div>
    )
  }
  return children
}
