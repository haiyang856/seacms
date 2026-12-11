export function PosterSkeleton({ count = 6 }) {
  return (
    <div className="grid grid--3">
      {Array.from({ length: count }).map((_, index) => (
        <div className="poster poster--grid" key={index}>
          <div className="poster__frame skeleton" />
          <div className="skeleton skeleton--line" />
          <div className="skeleton skeleton--line skeleton--short" />
        </div>
      ))}
    </div>
  )
}

export function ShelfSkeleton({ count = 3 }) {
  return (
    <div className="shelf">
      {Array.from({ length: count }).map((_, index) => (
        <div className="poster poster--shelf" key={index}>
          <div className="poster__frame skeleton" />
          <div className="skeleton skeleton--line" />
        </div>
      ))}
    </div>
  )
}

export function RowSkeleton({ count = 5 }) {
  return (
    <div className="rank-list">
      {Array.from({ length: count }).map((_, index) => (
        <div className="skeleton skeleton--row" key={index} />
      ))}
    </div>
  )
}
