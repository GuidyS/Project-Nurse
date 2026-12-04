export function uploadUrl(value: unknown, apiBaseUrl = import.meta.env.VITE_API_BASE_URL || "http://localhost:8080"): string {
  const raw = String(value ?? "").trim();
  if (!raw) return "";

  let path = raw.replace(/^\/+/, "");
  if (/^https?:\/\//i.test(raw)) {
    try {
      const url = new URL(raw);
      if (!/^(?:www\.)?(?:mistest\.xyz|nursemis\.com)$/i.test(url.hostname)) return raw;
      path = url.pathname.replace(/^\/+/, "");
    } catch {
      return raw;
    }
  }

  if (path.startsWith("api/uploads/")) path = path.slice(4);
  const base = apiBaseUrl.replace(/\/$/, "");
  if (path.startsWith("uploads/")) {
    return `${base}/index.php?page=media&path=${encodeURIComponent(path)}`;
  }
  return /^https?:\/\//i.test(raw) ? raw : `${base}/${path}`;
}
