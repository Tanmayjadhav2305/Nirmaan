import { useEffect, useState } from "react";
import styles from "./ImageGallery.module.css";

export type GalleryImage = {
  id: string | number;
  url: string;
  kind?: string;
  alt?: string;
};

type Props = {
  images: GalleryImage[];
  emptyLabel?: string;
};

export function ImageGallery({ images, emptyLabel = "No images yet." }: Props) {
  const [active, setActive] = useState<GalleryImage | null>(null);

  useEffect(() => {
    if (!active) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setActive(null);
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [active]);

  if (!images.length) {
    return <p style={{ color: "var(--text-muted)", margin: 0 }}>{emptyLabel}</p>;
  }

  return (
    <>
      <div className={styles.grid}>
        {images.map((img) => (
          <button
            key={img.id}
            type="button"
            className={styles.thumb}
            onClick={() => setActive(img)}
            title={img.kind ?? img.alt ?? "Open"}
          >
            <img src={img.url} alt={img.alt ?? img.kind ?? "Attachment"} loading="lazy" />
            {img.kind ? <span className={styles.kind}>{img.kind}</span> : null}
          </button>
        ))}
      </div>
      {active ? (
        <div className={styles.lightbox} onClick={() => setActive(null)} role="dialog" aria-modal="true">
          <button type="button" className={styles.lightboxClose} onClick={() => setActive(null)}>
            Close
          </button>
          <img
            src={active.url}
            alt={active.alt ?? active.kind ?? "Attachment"}
            onClick={(e) => e.stopPropagation()}
          />
        </div>
      ) : null}
    </>
  );
}
