// banner.js
const SKILL_ORDERS = {
  rs3: [
    "Overall","Attack","Defence","Strength","Constitution","Ranged","Prayer","Magic",
    "Cooking","Woodcutting","Fletching","Fishing","Firemaking","Crafting","Smithing",
    "Mining","Herblore","Agility","Thieving","Slayer","Farming","Runecrafting",
    "Hunter","Construction","Summoning","Dungeoneering","Divination","Invention","Archaeology","Necromancy"
  ],
  osrs: [
    "Overall","Attack","Defence","Strength","Hitpoints","Ranged","Prayer","Magic",
    "Cooking","Woodcutting","Fletching","Fishing","Firemaking","Crafting","Smithing",
    "Mining","Herblore","Agility","Thieving","Slayer","Farming","Runecrafting",
    "Hunter","Construction","Sailing"
  ]
};

function validPlayer(value) {
  return /^[A-Za-z0-9 _-]{1,12}$/.test(value) && /[A-Za-z0-9]/.test(value);
}

function siteBase() {
  const configured = window.RSBG_CONFIG?.SITE_URL?.trim();
  return new URL(configured ? configured.replace(/\/?$/, "/") : "./", window.location.href);
}

async function fetchHiscores(username, game) {
  const url = new URL(window.RSBG_CONFIG?.HISCORES_PROXY_URL || "proxy.php", window.location.href);
  url.searchParams.set("player", username);
  url.searchParams.set("game", game);
  const res = await fetch(url);
  if (res.status === 404) throw new Error("Player not found in the selected game's HiScores.");
  if (res.status === 429) throw new Error("Too many lookups. Wait a minute and try again.");
  if (!res.ok) throw new Error("HiScores are temporarily unavailable. Try again shortly.");
  const skills = parseHiscores(await res.text(), game);
  return { skills, stale: res.headers.get("X-RSBG-Cache") === "STALE" };
}

function parseHiscores(csv, game) {
  const lines = csv.trim().split(/\r?\n/);
  return SKILL_ORDERS[game].map((name, index) => {
    const line = lines[index] || "";
    const match = /^(-?\d+),(-?\d+),(-?\d+)$/.exec(line);
    if (!match) throw new Error("HiScores returned incomplete stats. Try again shortly.");
    const level = Number(match[2]);
    const xp = Number(match[3]);
    return { name, level: level < 0 ? null : level, xp: xp < 0 ? null : xp };
  });
}

const ICON_MAP_RS3 = {
  Overall: "icons/overall.png",
  Attack: "icons/attack_detail.png",
  Defence: "icons/defence_detail.png",
  Strength: "icons/strength_detail.png",
  Constitution: "icons/constitution_detail.png",
  Ranged: "icons/ranged_detail.png",
  Prayer: "icons/prayer_detail.png",
  Magic: "icons/magic_detail.png",
  Cooking: "icons/cooking_detail.png",
  Woodcutting: "icons/woodcutting_detail.png",
  Fletching: "icons/fletching_detail.png",
  Fishing: "icons/fishing_detail.png",
  Firemaking: "icons/firemaking_detail.png",
  Crafting: "icons/crafting_detail.png",
  Smithing: "icons/smithing_detail.png",
  Mining: "icons/mining_detail.png",
  Herblore: "icons/herblore_detail.png",
  Agility: "icons/agility_detail.png",
  Thieving: "icons/thieving_detail.png",
  Slayer: "icons/slayer_detail.png",
  Farming: "icons/farming_detail.png",
  Runecrafting: "icons/runecrafting_detail.png",
  Hunter: "icons/hunter_detail.png",
  Construction: "icons/construction_detail.png",
  Summoning: "icons/summoning_detail.png",
  Dungeoneering: "icons/dungeoneering_detail.png",
  Divination: "icons/divination_detail.png",
  Invention: "icons/invention_detail.png",
  Archaeology: "icons/archaeology_detail.png",
  Necromancy: "icons/necromancy.png"
};

const ICON_MAP_OSRS = {
  Overall: "icons/overall.png",
  Attack: "icons/osrs_attack_detail.png",
  Defence: "icons/osrs_defence_detail.png",
  Strength: "icons/osrs_strength_detail.png",
  Hitpoints: "icons/osrs_hitpoints_detail.png",
  Ranged: "icons/osrs_ranged_detail.png",
  Prayer: "icons/osrs_prayer_detail.png",
  Magic: "icons/osrs_magic_detail.png",
  Cooking: "icons/osrs_cooking_detail.png",
  Woodcutting: "icons/osrs_woodcutting_detail.png",
  Fletching: "icons/osrs_fletching_detail.png",
  Fishing: "icons/osrs_fishing_detail.png",
  Firemaking: "icons/osrs_firemaking_detail.png",
  Crafting: "icons/osrs_crafting_detail.png",
  Smithing: "icons/osrs_smithing_detail.png",
  Mining: "icons/osrs_mining_detail.png",
  Herblore: "icons/osrs_herblore_detail.png",
  Agility: "icons/osrs_agility_detail.png",
  Thieving: "icons/osrs_thieving_detail.png",
  Slayer: "icons/osrs_slayer_detail.png",
  Farming: "icons/osrs_farming_detail.png",
  Runecrafting: "icons/osrs_runecrafting_detail.png",
  Hunter: "icons/osrs_hunter_detail.png",
  Construction: "icons/osrs_construction_detail.png",
  Sailing: "icons/osrs_sailing.png"
};

function renderSkills(skills, container, game) {
  const icons = game === "rs3" ? ICON_MAP_RS3 : ICON_MAP_OSRS;
  container.replaceChildren(...skills.slice(1).map(skill => {
    const item = document.createElement("li");
    item.className = "skill-tile";
    item.title = `${skill.name}: Lv ${formatLevel(skill.level)} (${skill.xp ?? "-"} XP)`;

    const img = document.createElement("img");
    img.className = "skill-icon";
    img.src = icons[skill.name];
    img.alt = skill.name;

    const level = document.createElement("span");
    level.className = "skill-level";
    level.textContent = formatLevel(skill.level);

    item.append(img, level);
    return item;
  }));
}

function formatLevel(level) {
  return level ?? "-";
}
