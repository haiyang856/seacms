const base = { fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round' }

function Svg({ size = 22, children, ...rest }) {
  return (
    <svg viewBox="0 0 24 24" width={size} height={size} aria-hidden="true" {...rest}>
      {children}
    </svg>
  )
}

export function HomeIcon({ size = 22, active = false }) {
  return (
    <Svg size={size} fill={active ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.8" strokeLinejoin="round">
      <path d="M3.2 10.6 12 3.5l8.8 7.1V20a1 1 0 0 1-1 1h-5.1v-5.6H9.3V21H4.2a1 1 0 0 1-1-1v-9.4Z" />
    </Svg>
  )
}

export function ShortIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="4" y="5" width="16" height="14" rx="3" />
      <path d="M10.4 9.4 15 12l-4.6 2.6V9.4Z" fill="currentColor" stroke="none" />
    </Svg>
  )
}

export function RankIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="4" y="13" width="4" height="7" rx="1.2" />
      <rect x="10" y="8" width="4" height="12" rx="1.2" />
      <rect x="16" y="4" width="4" height="16" rx="1.2" />
    </Svg>
  )
}

export function GridIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="4" y="4" width="6.4" height="6.4" rx="1.6" fill="currentColor" stroke="none" />
      <rect x="13.6" y="4" width="6.4" height="6.4" rx="1.6" fill="currentColor" stroke="none" />
      <rect x="4" y="13.6" width="6.4" height="6.4" rx="1.6" fill="currentColor" stroke="none" />
      <rect x="13.6" y="13.6" width="6.4" height="6.4" rx="1.6" fill="currentColor" stroke="none" />
    </Svg>
  )
}

export function ScreenIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="3.2" y="5" width="17.6" height="11" rx="2.2" />
      <path d="M8 20h8M12 16v4" />
      <path d="M7 9.6h10" opacity=".55" />
    </Svg>
  )
}

export function UserIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <circle cx="12" cy="8.2" r="3.6" />
      <path d="M4.6 20c.7-3.6 3.7-5.6 7.4-5.6s6.7 2 7.4 5.6" />
    </Svg>
  )
}

export function SearchIcon({ size = 20 }) {
  return (
    <Svg size={size} {...base}>
      <circle cx="11" cy="11" r="6.4" />
      <path d="m16 16 3.6 3.6" />
    </Svg>
  )
}

export function SparkleIcon({ size = 20 }) {
  return (
    <svg viewBox="0 0 24 24" width={size} height={size} aria-hidden="true">
      <defs>
        <linearGradient id="sparkGrad" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#7de2ff" />
          <stop offset=".5" stopColor="#9b8bff" />
          <stop offset="1" stopColor="#ff8ad8" />
        </linearGradient>
      </defs>
      <path d="M12 2.6l1.7 4.9 4.9 1.7-4.9 1.7L12 15.8l-1.7-4.9-4.9-1.7 4.9-1.7L12 2.6Z" fill="url(#sparkGrad)" />
      <path d="M18.4 14.4l.9 2.5 2.5.9-2.5.9-.9 2.5-.9-2.5-2.5-.9 2.5-.9.9-2.5Z" fill="url(#sparkGrad)" opacity=".9" />
    </svg>
  )
}

export function ChevronRight({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <path d="m9.5 5.5 6.5 6.5-6.5 6.5" />
    </Svg>
  )
}

export function ArrowUpIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M12 19V5.4M5.8 11.6 12 5.4l6.2 6.2" />
    </Svg>
  )
}

export function BackIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M14.5 4.8 7.3 12l7.2 7.2" />
    </Svg>
  )
}

export function HeartIcon({ size = 18, filled = false }) {
  return (
    <Svg size={size} fill={filled ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.8" strokeLinejoin="round">
      <path d="M12 20s-7.4-4.4-7.4-9.4A4.3 4.3 0 0 1 12 7.7a4.3 4.3 0 0 1 7.4 2.9C19.4 15.6 12 20 12 20Z" />
    </Svg>
  )
}

export function CommentVoteIcon({ size = 14, down = false, filled = false }) {
  return (
    <Svg
      size={size}
      {...base}
      fill={filled ? 'currentColor' : 'none'}
      style={down ? { transform: 'rotate(180deg)' } : undefined}
    >
      <path d="M7 10v11" />
      <path d="M7 10H4.6A1.6 1.6 0 0 0 3 11.6v7.8A1.6 1.6 0 0 0 4.6 21H7m0-11 3.1-6.2a2.7 2.7 0 0 1 4.9 2.3L14 10h4.1a2 2 0 0 1 1.94 2.48l-1.8 7.2A2 2 0 0 1 16.3 21H7" />
    </Svg>
  )
}

export function PlayIcon({ size = 16 }) {
  return (
    <svg viewBox="0 0 24 24" width={size} height={size} aria-hidden="true">
      <path d="M8.2 5.6 18.4 12 8.2 18.4V5.6Z" fill="currentColor" />
    </svg>
  )
}

export function ReportIcon({ size = 15 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M12 3.8 21 19.6H3L12 3.8Z" />
      <path d="M12 9.2v4.5" />
      <path d="M12 16.8h.01" strokeWidth="2.2" />
    </Svg>
  )
}

export function CloseIcon({ size = 20 }) {
  return (
    <Svg size={size} {...base}>
      <path d="m6 6 12 12M18 6 6 18" />
    </Svg>
  )
}

export function StarIcon({ size = 14 }) {
  return (
    <svg viewBox="0 0 24 24" width={size} height={size} aria-hidden="true">
      <path d="m12 3.3 2.6 5.5 6 .8-4.4 4.2 1.1 6-5.3-2.9-5.3 2.9 1.1-6L3.4 9.6l6-.8L12 3.3Z" fill="currentColor" />
    </svg>
  )
}

export function TvIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="3.4" y="7" width="17.2" height="11.4" rx="2" />
      <path d="m8.6 3.6 3.4 3.4 3.4-3.4" />
    </Svg>
  )
}

export function FilmIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="3.4" y="4.4" width="17.2" height="15.2" rx="2.4" />
      <path d="M8.2 4.4v15.2M15.8 4.4v15.2M3.4 9.4h4.8M3.4 14.6h4.8M15.8 9.4h4.8M15.8 14.6h4.8" />
    </Svg>
  )
}

export function KidIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <circle cx="12" cy="12" r="8.4" />
      <path d="M8.6 14.2c.9 1.2 2 1.8 3.4 1.8s2.5-.6 3.4-1.8" />
      <path d="M9 9.6h.01M15 9.6h.01" strokeWidth="2.4" />
    </Svg>
  )
}

export function FilterIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M4 6h16M7 12h10M10 18h4" />
    </Svg>
  )
}

export function TopicIcon({ size = 22 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="4" y="5.4" width="16" height="12.6" rx="2.2" />
      <path d="M7.4 5.4V3.8M16.6 5.4V3.8M7 10.4h10M7 14h6.4" />
    </Svg>
  )
}

export function SendIcon({ size = 18 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M20.5 3.8 3.6 10.2l6.3 2.6M20.5 3.8l-6.2 16.4-3.1-6.8M20.5 3.8 9.9 12.8" />
    </Svg>
  )
}

export function ClockIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <circle cx="12" cy="12" r="8.4" />
      <path d="M12 7.6V12l3 1.8" />
    </Svg>
  )
}

export function AlertIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M12 4.2 20.6 19.4H3.4L12 4.2Z" />
      <path d="M12 9.8v3.8" />
      <path d="M12 16.4h.01" strokeWidth="2.2" />
    </Svg>
  )
}

export function InfoIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <circle cx="12" cy="12" r="8.6" />
      <path d="M12 10.8v5.4" />
      <path d="M12 7.6h.01" strokeWidth="2.2" />
    </Svg>
  )
}

export function PaletteIcon({ size = 17 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M12 3.4a8.6 8.6 0 0 0 0 17.2h1.3a1.8 1.8 0 0 0 1.6-2.6l-.4-.8a1.7 1.7 0 0 1 1.5-2.5h1.4a3.2 3.2 0 0 0 3.2-3.2C20.6 6.9 16.8 3.4 12 3.4Z" />
      <circle cx="7.4" cy="9.2" r="1.1" fill="currentColor" stroke="none" />
      <circle cx="11.2" cy="7" r="1.1" fill="currentColor" stroke="none" />
      <circle cx="15.4" cy="8" r="1.1" fill="currentColor" stroke="none" />
      <circle cx="6.6" cy="13.2" r="1.1" fill="currentColor" stroke="none" />
    </Svg>
  )
}

export function CheckIcon({ size = 12 }) {
  return (
    <Svg size={size} {...base} strokeWidth={2.4}>
      <path d="m5 12.4 4.2 4.1L19 6.8" />
    </Svg>
  )
}

export function LogoutIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M10 4.5H5.4A1.4 1.4 0 0 0 4 5.9v12.2a1.4 1.4 0 0 0 1.4 1.4H10" />
      <path d="M14.5 8.2 18.3 12l-3.8 3.8M18.3 12H9.5" />
    </Svg>
  )
}

export function RefreshIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M19.6 12a7.6 7.6 0 1 1-2.3-5.4" />
      <path d="M19.8 4.4v4.6h-4.6" />
    </Svg>
  )
}

export function FireIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <path d="M12 3.4c2.5 2.8 1.2 4.6.4 5.8-.5.8-.3 1.8.6 2.1.9.3 1.5-.3 1.8-1.2 1.5 1.4 2.3 3 2.3 4.7a5.1 5.1 0 0 1-10.2 0c0-2.3 1.3-4.2 2.7-5.8.9-1.1 1.8-2.4 2.4-5.6Z" />
    </Svg>
  )
}

export function MicIcon({ size = 16 }) {
  return (
    <Svg size={size} {...base}>
      <rect x="9.4" y="3.4" width="5.2" height="10" rx="2.6" />
      <path d="M6 11.4a6 6 0 0 0 12 0M12 17.6v3" />
    </Svg>
  )
}
