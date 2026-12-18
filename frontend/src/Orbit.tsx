import { Check, Send, UserRound, Star } from "lucide-react";
import "./orbit.css";
export default function Orbit() {
  return (
    <div
      className="scene"
      aria-hidden
      onPointerMove={(e) => {
        if (
          !matchMedia("(prefers-reduced-motion: reduce), (pointer:coarse)")
            .matches
        ) {
          const r = e.currentTarget.getBoundingClientRect();
          e.currentTarget.style.setProperty(
            "--turn",
            ((e.clientX - r.left) / r.width - 0.5) * 26 + "deg",
          );
        }
      }}
    >
      <div className="orbit">
        <div className="ring" />
        <div className="ring second" />
        <div className="bag">
          <div className="handle" />
          <div className="flap" />
          <div className="lock" />
        </div>
        <div className="resume">
          <UserRound />
          <span />
          <span />
          <span />
          <Check />
        </div>
        <div className="plane">
          <Send />
        </div>
        <Star className="star" />
        <div className="ball" />
        <div className="ball mint" />
      </div>
    </div>
  );
}
