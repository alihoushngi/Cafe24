import { useEffect, useRef, useState } from "react";
import jsQR from "jsqr";
import { Button } from "@/ui/Button";

export function QrScanner({ onScan }: { onScan: (value: string) => void }) {
  const video = useRef<HTMLVideoElement>(null);
  const [error, setError] = useState("");
  const [link, setLink] = useState("");
  useEffect(() => {
    let active = true;
    let stream: MediaStream | undefined;
    let timer: ReturnType<typeof setTimeout>;
    const canvas = document.createElement("canvas");
    const context = canvas.getContext("2d", { willReadFrequently: true });
    void (async () => {
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: "environment" } }, audio: false });
        if (!active) { stream.getTracks().forEach(track => track.stop()); return; }
        if (!video.current || !context) throw new Error("camera");
        video.current.srcObject = stream;
        await video.current.play();
        const scan = () => {
          if (!active || !video.current) return;
          if (video.current.readyState >= 2) {
            canvas.width = Math.min(720, video.current.videoWidth);
            canvas.height = Math.round(canvas.width * video.current.videoHeight / video.current.videoWidth);
            context.drawImage(video.current, 0, 0, canvas.width, canvas.height);
            const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
            const result = jsQR(pixels.data, pixels.width, pixels.height, { inversionAttempts: "dontInvert" });
            if (result) { onScan(result.data); timer = setTimeout(scan, 2000); return; }
          }
          timer = setTimeout(scan, 250);
        };
        scan();
      } catch { if (active) setError("دوربین باز نشد؛ دسترسی دوربین را فعال کنید یا لینک QR میز را وارد کنید."); }
    })();
    return () => { active = false; clearTimeout(timer); stream?.getTracks().forEach(track => track.stop()); };
  }, [onScan]);
  return <div className="c24-stack"><p>QR روی میز را داخل کادر قرار دهید؛ سبد شما حفظ می‌شود.</p>{error && <p role="alert">{error}</p>}<video ref={video} playsInline muted className="c24-scanner" aria-label="دوربین اسکن QR میز" /><label className="c24-field"><span>لینک QR میز (اگر دوربین در دسترس نیست)</span><input className="c24-input" type="url" dir="ltr" value={link} onChange={e => setLink(e.target.value)} /></label><Button disabled={!link.trim()} onClick={() => onScan(link)}>تأیید لینک میز</Button></div>;
}
