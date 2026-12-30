import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, ChevronDown, Pause, Play, ShieldCheck, Zap } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const DEFAULT_VIDEO = (import.meta.env.VITE_HERO_VIDEO_URL as string | undefined) || '/videos/mapx-hero.mp4';
const DEFAULT_POSTER = (import.meta.env.VITE_HERO_POSTER_URL as string | undefined) || '/images/hero-poster.jpg';

interface HeroVideoProps {
  videoSrc?: string;
  posterSrc?: string;
}

export function HeroVideo({ videoSrc = DEFAULT_VIDEO, posterSrc = DEFAULT_POSTER }: HeroVideoProps) {
  const { user } = useAuth();
  const videoRef = useRef<HTMLVideoElement | null>(null);
  const [videoAvailable, setVideoAvailable] = useState(Boolean(videoSrc));
  const [videoLoaded, setVideoLoaded] = useState(false);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    const el = videoRef.current;
    if (!el || !videoSrc) return;

    setVideoAvailable(true);
    setVideoLoaded(false);

    const playPromise = el.play();
    if (playPromise !== undefined) {
      playPromise
        .then(() => setPaused(false))
        .catch(() => {
          // Autoplay blocked by browser policy; keep poster visible and allow manual play.
          setPaused(true);
        });
    }
  }, [videoSrc]);

  const togglePlayback = () => {
    const el = videoRef.current;
    if (!el || !videoAvailable) return;
    if (el.paused) {
      void el.play().then(() => setPaused(false)).catch(() => {});
    } else {
      el.pause();
      setPaused(true);
    }
  };

  return (
    <section id="home" className="hero-section">
      {/* Static high-res poster / fallback background */}
      <div
        className="hero-poster"
        style={{ backgroundImage: `url(${posterSrc})` }}
        aria-hidden="true"
      />

      {/* Configurable cinematic looping video */}
      {videoAvailable && (
        <video
          ref={videoRef}
          className={`hero-video ${videoLoaded ? 'is-ready' : ''}`}
          autoPlay
          muted
          loop
          playsInline
          preload="metadata"
          poster={posterSrc}
          onCanPlay={() => setVideoLoaded(true)}
          onError={() => setVideoAvailable(false)}
          aria-hidden="true"
        >
          <source src={videoSrc} type="video/mp4" />
        </video>
      )}

      {/* Dark cinematic gradient overlay */}
      <div className="hero-overlay" aria-hidden="true" />
      <div className="hero-accent-line" aria-hidden="true" />

      <div className="hero-inner">
        <div className="hero-content">
          <div className="hero-pill">
            <span className="hero-pill-dot" />
            PRECISION ECU CALIBRATION PLATFORM
          </div>

          <h1 className="hero-title">
            UNLOCK YOUR <span>ENGINE&apos;S</span> POTENTIAL
          </h1>

          <p className="hero-subtitle">
            Professional ECU file services, secure file exchange and a powerful token-based platform.
          </p>

          <div className="hero-actions">
            <Link
              to={user ? '/dashboard' : '/login?mode=register'}
              className="btn btn-primary btn-lg"
            >
              {user ? 'Open Dashboard' : 'Get Started'} <ArrowRight size={18} />
            </Link>
            <a href="#services" className="btn btn-hero-outline btn-lg">
              Explore Services
            </a>
          </div>

          <div className="hero-trust">
            <div><ShieldCheck size={17} /> Encrypted Private File Storage</div>
            <div><Zap size={17} /> Token Reservation Protection</div>
          </div>
        </div>
      </div>

      {/* Video Play / Pause control */}
      {videoAvailable && videoLoaded && (
        <button
          type="button"
          className="hero-video-toggle"
          onClick={togglePlayback}
          aria-label={paused ? 'Play background video' : 'Pause background video'}
          title={paused ? 'Play background video' : 'Pause background video'}
        >
          {paused ? <Play size={16} /> : <Pause size={16} />}
          <span>{paused ? 'Play' : 'Pause'}</span>
        </button>
      )}

      <a href="#brands" className="hero-scroll" aria-label="Scroll to explore">
        <ChevronDown size={22} />
      </a>
    </section>
  );
}
