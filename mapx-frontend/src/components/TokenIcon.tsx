interface TokenIconProps {
  size?: number;
  className?: string;
}

/** MAP X Token mark: red hexagon with a stylized X and coin rim. */
export function TokenIcon({ size = 24, className }: TokenIconProps) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 40 40"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      className={className}
      aria-label="MAP X Token"
      role="img"
    >
      <circle cx="20" cy="20" r="18.5" fill="#FFF1F0" stroke="#E10600" strokeWidth="2" />
      <path
        d="M20 5.5L32.5 12.75V27.25L20 34.5L7.5 27.25V12.75L20 5.5Z"
        fill="#E10600"
      />
      <path
        d="M15 14L25 26M25 14L15 26"
        stroke="white"
        strokeWidth="2.8"
        strokeLinecap="round"
      />
    </svg>
  );
}
