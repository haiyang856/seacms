import { useCallback, useEffect, useRef, useState } from 'react'

export default function useRemote(loader, deps = [], options = {}) {
  const loaderRef = useRef(loader)
  loaderRef.current = loader
  const [state, setState] = useState({ data: options.initial ?? null, loading: true, error: null })
  const [tick, setTick] = useState(0)
  useEffect(() => {
    let alive = true
    setState((prev) => ({ data: options.keepData ? prev.data : (options.initial ?? null), loading: true, error: null }))
    loaderRef.current().then((data) => {
      if (alive) setState({ data, loading: false, error: null })
    }).catch((error) => {
      if (alive) setState((prev) => ({ data: options.keepData ? prev.data : null, loading: false, error }))
    })
    return () => { alive = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, tick])
  const reload = useCallback(() => setTick((value) => value + 1), [])
  return { ...state, reload }
}
