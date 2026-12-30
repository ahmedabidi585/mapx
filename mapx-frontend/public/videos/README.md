# Hero Background Video

Place your licensed automotive hero background video in this directory as:

```
mapx-hero.mp4
```

The public homepage (`HomePage.tsx` / `HeroVideo.tsx`) automatically loads:
- Video: `VITE_HERO_VIDEO_URL` (defaults to `/videos/mapx-hero.mp4`)
- Fallback poster image: `VITE_HERO_POSTER_URL` (defaults to `/images/hero-poster.jpg`)

Recommended specs for fast loading and smooth looping:
- Format: MP4 (H.264), optional WebM
- Resolution: 1920x1080 (16:9)
- Duration: 10–25 seconds seamless loop
- Audio: none / muted
- File size: under 15 MB (compressed for web streaming)

When no video file is present or while loading, the component seamlessly falls back to the high-resolution studio image at `/images/hero-poster.jpg`.
