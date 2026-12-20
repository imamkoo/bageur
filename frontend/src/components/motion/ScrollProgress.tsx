import { m, useReducedMotion, useScroll, useSpring } from 'framer-motion'

export function ScrollProgress() {
  const { scrollYProgress } = useScroll()
  const reduce = useReducedMotion()
  const smooth = useSpring(scrollYProgress, { stiffness: 140, damping: 30, restDelta: 0.001 })

  return (
    <m.div
      aria-hidden="true"
      className="pointer-events-none fixed inset-x-0 top-[var(--app-safe-top)] z-[80] h-[2px] origin-left bg-[linear-gradient(90deg,#f59e0b,#c2410c_48%,#eab308)]"
      style={{ scaleX: reduce ? scrollYProgress : smooth }}
    />
  )
}
