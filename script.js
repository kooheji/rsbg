const BANNER_SIZES = {
  rs3: { width: 500, height: 260 },
  osrs: { width: 400, height: 270 }
};
const form = document.getElementById("generatorForm");
const usernameInput = document.getElementById("username");
const generateBtn = document.getElementById("generateBtn");
const preview = document.getElementById("preview");
const placeholder = preview.firstElementChild.cloneNode(true);
const embedCodeArea = document.getElementById("embedCode");
const copyEmbedBtn = document.getElementById("copyEmbedBtn");
const statusPill = document.getElementById("statusPill");
const toast = document.getElementById("toast");

let activePreview = null;
let previewTimeout;
let toastTimeout;

function resetResult() {
  clearTimeout(previewTimeout);
  clearTimeout(toastTimeout);
  activePreview = null;
  generateBtn.disabled = false;
  generateBtn.classList.remove("is-loading");
  statusPill.textContent = "Ready";
  statusPill.className = "status-pill";
  embedCodeArea.value = "";
  embedCodeArea.classList.remove("copied");
  copyEmbedBtn.disabled = true;
  copyEmbedBtn.classList.remove("copied");
  copyEmbedBtn.textContent = "Copy Embed";
  toast.classList.remove("show");
  preview.className = "preview-box placeholder";
  preview.replaceChildren(placeholder.cloneNode(true));
}

function setStatus(text, state) {
  statusPill.textContent = text;
  statusPill.className = `status-pill ${state}`;
}

function createFrame(base, username, game, isPreview = false) {
  const frame = document.createElement("iframe");
  const url = new URL("signature.html", base);
  url.searchParams.set("username", username);
  url.searchParams.set("game", game);
  if (isPreview) url.searchParams.set("preview", "1");
  frame.src = url.href;
  frame.title = `${username} · ${game === "osrs" ? "OSRS" : "RuneScape 3"} HiScores banner`;
  frame.width = BANNER_SIZES[game].width;
  frame.height = BANNER_SIZES[game].height;
  return frame;
}

function showError(message) {
  resetResult();
  setStatus("Error", "error");
  preview.className = "preview-box error";
  const card = document.createElement("div");
  card.className = "error-card";
  const title = document.createElement("strong");
  title.textContent = "Could not generate banner";
  const detail = document.createElement("p");
  detail.textContent = message;
  card.append(title, detail);
  preview.replaceChildren(card);
}

form.addEventListener("submit", (event) => {
  event.preventDefault();
  resetResult();
  const username = usernameInput.value.trim();
  const game = form.elements.game.value;
  if (!validPlayer(username)) {
    showError("Use 1–12 letters, numbers, spaces, underscores, or hyphens, with at least one letter or number.");
    usernameInput.focus();
    return;
  }

  generateBtn.disabled = true;
  generateBtn.classList.add("is-loading");
  setStatus("Loading", "loading");
  preview.className = "preview-box loading";
  const loader = document.createElement("div");
  loader.className = "loader-card";
  loader.innerHTML = '<span class="loader-ring" aria-hidden="true"></span><p>Fetching live HiScores…</p>';
  const frame = createFrame(window.location.href, username, game, true);
  frame.hidden = true;
  activePreview = { frame, loader, username, game };
  preview.replaceChildren(loader, frame);
  previewTimeout = setTimeout(() => showError("The lookup timed out. Try again shortly."), 12000);
});

window.addEventListener("message", (event) => {
  if (!activePreview || event.origin !== window.location.origin ||
      event.source !== activePreview.frame.contentWindow || event.data?.type !== "rsbg:preview") {
    return;
  }
  const { frame, loader, username, game } = activePreview;
  activePreview = null;
  clearTimeout(previewTimeout);
  if (!event.data.ok) {
    showError(event.data.message);
    return;
  }

  generateBtn.disabled = false;
  generateBtn.classList.remove("is-loading");
  setStatus(event.data.stale ? "Using cached stats" : "Generated", "success");
  preview.className = "preview-box has-result";
  loader.remove();
  frame.hidden = false;

  const embed = createFrame(siteBase(), username, game);
  embed.loading = "lazy";
  embed.style.border = "0";
  embed.referrerPolicy = "no-referrer";
  embedCodeArea.value = embed.outerHTML;
  copyEmbedBtn.disabled = false;
});

usernameInput.addEventListener("input", resetResult);
form.querySelectorAll('input[name="game"]').forEach(input => input.addEventListener("change", () => {
  document.body.dataset.game = input.value;
  resetResult();
}));

copyEmbedBtn.addEventListener("click", async () => {
  const code = embedCodeArea.value;
  if (!code) return;

  let copied = false;
  try {
    await navigator.clipboard.writeText(code);
    copied = true;
  } catch {
    embedCodeArea.focus();
    embedCodeArea.select();
    copied = document.execCommand("copy");
  }
  if (embedCodeArea.value !== code) return;

  if (copied) {
    embedCodeArea.classList.add("copied");
    copyEmbedBtn.classList.add("copied");
    copyEmbedBtn.textContent = "Copied";
  }
  toast.textContent = copied ? "Copied to clipboard" : "Copy the selected code manually";
  toast.classList.add("show");
  clearTimeout(toastTimeout);
  toastTimeout = setTimeout(() => {
    embedCodeArea.classList.remove("copied");
    copyEmbedBtn.classList.remove("copied");
    copyEmbedBtn.textContent = "Copy Embed";
    toast.classList.remove("show");
  }, 1800);
});
