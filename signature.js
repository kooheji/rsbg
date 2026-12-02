(async () => {
  const params = new URLSearchParams(window.location.search);
  const username = (params.get("username") || "").trim();
  const game = params.get("game") ?? "rs3";
  const skillsList = document.getElementById("skills");
  const total = document.getElementById("totalLevel");
  document.querySelector(".banner-cta").href = siteBase().href;

  document.getElementById("banner").classList.add(game === "osrs" ? "game-osrs" : "game-rs3");
  document.getElementById("gameLogo").src = game === "osrs" ? "icons/osrs-logo.png" : "icons/rs3-logo.png";
  document.getElementById("username").textContent = validPlayer(username) ? username : "Player";

  // The generator uses the iframe's lookup instead of issuing a second request.
  function report(result) {
    if (params.get("preview") === "1" && window.parent !== window) {
      window.parent.postMessage({ type: "rsbg:preview", ...result }, window.location.origin);
    }
  }

  try {
    if (!validPlayer(username)) throw new Error(username ? "Invalid username." : "Missing username.");
    if (game !== "rs3" && game !== "osrs") throw new Error("Select RuneScape 3 or OSRS.");
    const { skills, stale } = await fetchHiscores(username, game);
    total.textContent = formatLevel(skills[0].level);
    renderSkills(skills, skillsList, game);
    if (stale) {
      total.title = "Showing cached HiScores while fresh stats are unavailable";
    }
    report({ ok: true, stale });
  } catch (error) {
    total.textContent = "-";
    const message = error instanceof TypeError ? "Could not reach HiScores. Try again shortly." : error.message;
    const state = document.createElement("li");
    state.className = "template-state";
    state.textContent = message;
    skillsList.replaceChildren(state);
    report({ ok: false, message });
  }
})();
