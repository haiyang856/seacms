export default function Chips({ items, value, onChange, scroll = true, className = '' }) {
  return (
    <div className={`chips${scroll ? ' chips--scroll' : ''} ${className}`.trim()} role="tablist">
      {items.map((item) => {
        const active = String(item.value) === String(value)
        return (
          <button
            key={`${item.value}-${item.label}`}
            type="button"
            role="tab"
            aria-selected={active}
            className={`chip${active ? ' is-active' : ''}`}
            onClick={() => onChange(item.value)}
          >
            {item.icon ? <span className="chip__icon">{item.icon}</span> : null}
            {item.label}
          </button>
        )
      })}
    </div>
  )
}
