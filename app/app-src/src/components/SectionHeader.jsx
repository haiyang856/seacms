import { ChevronRight } from './Icons'

export default function SectionHeader({ title, sub, more, onMore, children }) {
  return (
    <div className="section-head">
      <div className="section-head__main">
        {sub ? <span className="section-head__sub">{sub}</span> : null}
        <h2 className="section-head__title">{title}</h2>
      </div>
      {children}
      {more ? (
        <button type="button" className="section-head__more" onClick={onMore}>
          {more}
          <ChevronRight size={14} />
        </button>
      ) : null}
    </div>
  )
}
