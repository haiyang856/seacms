import React, { useEffect, useState } from 'react'
import { resolveAsset } from '../api/client'

export default function MemberAvatar({ member, className = '' }) {
  const [failed, setFailed] = useState(false)
  const picture = resolveAsset(member?.pic || '')
  useEffect(() => setFailed(false), [picture])
  const showImage = picture && !failed
  return <span className={`member-avatar ${className}`.trim()} aria-hidden="true">
    {showImage
      ? <img src={picture} alt="" referrerPolicy="no-referrer" onError={() => setFailed(true)} />
      : <span className="member-avatar-fallback">{member?.username?.slice(0, 1).toUpperCase() || 'T'}</span>}
  </span>
}
