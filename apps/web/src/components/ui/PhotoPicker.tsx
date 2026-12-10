import { useMemo } from "react";
import styles from "./PhotoPicker.module.css";

/** A file that is already saved on the server (shown first, can be removed). */
export type SavedFile = { id: number; url: string; name: string | null; isPdf: boolean };

type Props = {
  label: string;
  files: File[];
  onAdd: (files: FileList | null) => void;
  onRemove: (index: number) => void;
  hint?: string;
  /** File types the picker offers, e.g. "image/*,application/pdf". Defaults to images only. */
  accept?: string;
  /** What the files are called in the drop zone, e.g. "photos" or "invoice pages". */
  noun?: string;
  saved?: SavedFile[];
  onRemoveSaved?: (id: number) => void;
};

const isImage = (file: File) => file.type.startsWith("image/");

/** Drop-zone style picker with thumbnails. Parent owns the files and validation. */
export function PhotoPicker({
  label,
  files,
  onAdd,
  onRemove,
  hint = "JPG, PNG or WEBP · up to 10 MB each",
  accept = "image/*",
  noun = "photos",
  saved = [],
  onRemoveSaved,
}: Props) {
  // Object URLs are not revoked: the form is short-lived and StrictMode would revoke them early.
  const previews = useMemo(
    () => files.map((file) => ({ file, url: isImage(file) ? URL.createObjectURL(file) : null })),
    [files],
  );

  return (
    <div className={styles.wrap}>
      <span className={styles.label}>{label}</span>
      <label className={styles.dropzone}>
        <input
          type="file"
          accept={accept}
          multiple
          className={styles.input}
          onChange={(e) => {
            onAdd(e.target.files);
            e.target.value = "";
          }}
        />
        <span className={styles.plus} aria-hidden>
          +
        </span>
        <span className={styles.title}>
          {files.length + saved.length ? `Add more ${noun}` : `Add ${noun}`}
        </span>
        <span className={styles.hint}>{hint}</span>
      </label>

      {saved.length || previews.length ? (
        <ul className={styles.grid}>
          {saved.map((doc) => (
            <li key={`saved-${doc.id}`} className={styles.thumb}>
              <a href={doc.url} target="_blank" rel="noreferrer" title={doc.name ?? "Open"}>
                {doc.isPdf ? (
                  <span className={styles.doc}>
                    <strong>PDF</strong>
                    <span>{doc.name ?? "Invoice"}</span>
                  </span>
                ) : (
                  <img src={doc.url} alt={doc.name ?? "Saved file"} />
                )}
              </a>
              {onRemoveSaved ? (
                <button
                  type="button"
                  className={styles.remove}
                  aria-label={`Remove ${doc.name ?? "file"}`}
                  title="Remove"
                  onClick={() => onRemoveSaved(doc.id)}
                >
                  ×
                </button>
              ) : null}
            </li>
          ))}
          {previews.map((p, i) => (
            <li key={`${p.file.name}-${p.file.size}-${i}`} className={styles.thumb}>
              {p.url ? (
                <img src={p.url} alt={p.file.name} />
              ) : (
                <span className={styles.doc} title={p.file.name}>
                  <strong>{p.file.name.split(".").pop()?.toUpperCase() ?? "FILE"}</strong>
                  <span>{p.file.name}</span>
                </span>
              )}
              <button
                type="button"
                className={styles.remove}
                aria-label={`Remove ${p.file.name}`}
                title="Remove"
                onClick={() => onRemove(i)}
              >
                ×
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}
