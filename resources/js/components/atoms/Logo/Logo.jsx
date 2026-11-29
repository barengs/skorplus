import React from 'react';
import { Link } from 'react-router-dom';

export default function Logo({ collapsed = false, href = '/', size = 'md' }) {
  const isLg = size === 'lg';

  return (
    <Link to={href} className={`flex items-center ${isLg ? 'gap-3' : 'gap-2.5'} group no-underline`}>
      {collapsed ? (
        <img
          src="/assets/skorpluss_logo.png"
          alt="SkorPluss Logo"
          className={`${isLg ? 'w-12 h-12' : 'w-10 h-10'} object-contain group-hover:scale-105 transition-transform`}
        />
      ) : (
        <>
          {/* Dark mode: official full wordmark logo (white text) */}
          <img
            src="/assets/skorpluss_logo_full.png"
            alt="SkorPluss Learning Center"
            className={`hidden dark:block ${isLg ? 'h-12' : 'h-10'} w-auto object-contain group-hover:scale-[1.03] transition-transform`}
          />

          {/* Light mode: icon + colored text for crisp legibility on light backgrounds */}
          <div className="flex dark:hidden items-center gap-2.5">
            <img
              src="/assets/skorpluss_logo.png"
              alt="SkorPluss Logo"
              className={`${isLg ? 'w-12 h-12' : 'w-10 h-10'} object-contain group-hover:scale-105 transition-transform`}
            />
            <div className="flex flex-col leading-none">
              <span className={`font-black ${isLg ? 'text-xl tracking-tight' : 'text-base'}`}>
                <span className="text-blue-600">Skor</span>
                <span className="text-violet-600">Pluss</span>
              </span>
              <small className={`text-slate-500 ${isLg ? 'text-xs mt-0.5' : 'text-[10px]'} font-medium tracking-wide`}>
                Learning Center
              </small>
            </div>
          </div>
        </>
      )}
    </Link>
  );
}
