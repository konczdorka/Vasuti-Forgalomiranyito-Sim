import { GameModel } from "./state.js";
import { renderMenu, renderHUD, renderCanvas } from "./render.js";

const gameModel = new GameModel();

// DOM elemek
const menuScreen = document.querySelector("#menu-screen");
const gameScreen = document.querySelector("#game-screen");
const canvas = document.querySelector("#game-canvas");
const ctx = canvas.getContext("2d");

const authLoggedOutBox = document.querySelector("#auth-logged-out");
const authLoggedInBox = document.querySelector("#auth-logged-in");
const authCurrentUser = document.querySelector("#auth-current-user");
const authUsernameInput = document.querySelector("#auth-username");
const authPasswordInput = document.querySelector("#auth-password");
const loginBtn = document.querySelector("#login-button");
const registerBtn = document.querySelector("#register-button");
const logoutBtn = document.querySelector("#logout-button");

const nameInput = document.querySelector("#name-entry");
const diffSelect = document.querySelector("#diffSelect");
const startBtn = document.querySelector("#start-button");
const menuLoadBtn = document.querySelector("#menu-load-button");

const resumeStopBtn = document.querySelector("#resume-stop-button");
const resetBtn = document.querySelector("#reset-button");
const saveBtn = document.querySelector("#save-button");
const loadBtn = document.querySelector("#load-button");
const backToMenuBtn = document.querySelector("#back-to-menu");

const modalOverlay = document.querySelector("#modal-overlay");
const modalTitle = document.querySelector("#modal-title");
const modalMessage = document.querySelector("#modal-message");
const modalCloseBtn = document.querySelector("#modal-close-btn");

let lastTimestamp = 0;
let hasRecordedScore = false; //dicslista spam ellen
let currentUser = null;

async function apiRequest(url, options = {}) {
  const response = await fetch(url, {
    credentials: "same-origin",
    header: {
      "Content-Type": "application/json",
      ...(options.headers || {})
    },
    ...options
  })
  let data = {};
  try {
    data = await response.json();
  } catch {
    data = { ok: false, error: "Hibás szerverválasz."};
  }
  return { status: response.status, ok: response.ok, data };
}

function updateAuthUI() {
  if (currentUser) {
    authLoggedOutBox.classList.add("hidden");
    authLoggedInBox.classList.remove("hidden");
    authCurrentUser.textContent = currentUser.username;
    nameInput.value = currentUser.username;
    nameInput.readOnly = true;
  } else {
    authLoggedOutBox.classList.remove("hidden");
    authLoggedInBox.classList.add("hidden");
    authCurrentUser.textContent = "";
    nameInput.readOnly = false;
  }
}

function getLocalLeaderboard() {
  try {
    return (
      JSON.parse(localStorage.getItem("train_simulator_leaderboard")) || []
    );
  } catch {
    return [];
  }
}

function saveLocalLeaderboardEntry(entry) {
  const list = getLocalLeaderboard();
  list.push(entry);
  list.sort((a, b) => a.fails - b.fails || a.rawTime - b.rawTime);
  localStorage.setItem("train_simulator_leaderboard", JSON.stringify(list));
}

async function fetchLeaderboard(levelId = 0) {
  try {
    const query = levelId > 0 ? `levelId=${encodeURIComponent(levelId)}` : "";
    const res = await apiRequest(`./api/scoreboard.php${query}`, {method: "GET"});
    if (res.ok && Array.isArray(res.data.entries)) {
      return res.data.entries;
    }
  } catch {
  }
  return getLocalLeaderboard();
}

async function submitScore(entry) {
  saveLocalLeaderboardEntry(entry);
  try {
    await apiRequest("./api/scoreboard.php", {
      method: "POST",
      body: JSON.stringify({
        name: entry.name,
        levelId: entry.levelId,
        rawTime: entry.rawTime,
        fails: entry.fails,
      }),
    });
  } catch {
    // Offline fallback már megtörtént
  }
}

async function refreshMenuScreen() {
  const selectedLevel = Number(diffSelect.value) || 0;
  const leaderboard = await fetchLeaderboard(selectedLevel);
  renderMenu(menuScreen, leaderboard);
  if (selectedLevel > 0) {
    diffSelect.value = String(selectedLevel);
  }
}

async function checkSession() {
  try {
    const res = await apiRequest("./api/session.php", { method: "GET" });
    if (res.ok && res.data.authenticated && res.data.user) {
      currentUser = res.data.user;
    } else {
      currentUser = null;
    }
  } catch {
    currentUser = null;
  }
  updateAuthUI();
}

loginBtn.addEventListener("click", async () => {
  const username = authUsernameInput.value.trim();
  const password = authPasswordInput.value;

  try {
    const res = await apiRequest("./api/login.php", {
      method: "POST",
      body: JSON.stringify({ username, password }),
    });
    if (!res.ok) {
      showModal("Bejelentkezési hiba", res.data.error || "Sikertelen belépés.");
      return;
    }
    currentUser = res.data.user;
    authPasswordInput.value = "";
    updateAuthUI();
    showModal("Üdvözlünk!", `Sikeres bejelentkezés: ${currentUser.username}`);
  } catch {
    showModal("Hálózati hiba", "Nem sikerült elérni a szervert.");
  }
});

registerBtn.addEventListener("click", async () => {
  const username = authUsernameInput.value.trim();
  const password = authPasswordInput.value;

  try {
    const res = await apiRequest("./api/register.php", {
      method: "POST",
      body: JSON.stringify({ username, password }),
    });
    if (!res.ok) {
      showModal("Regisztrációs hiba", res.data.error || "Sikertelen regisztráció.");
      return;
    }
    currentUser = res.data.user;
    authPasswordInput.value = "";
    updateAuthUI();
    showModal("Fiók létrehozva", `Sikeres regisztráció és belépés: ${currentUser.username}`);
  } catch {
    showModal("Hálózati hiba", "Nem sikerült elérni a szervert.");
  }
});

logoutBtn.addEventListener("click", async () => {
  try {
    await apiRequest("./api/logout.php", { method: "POST" });
  } finally {
    currentUser = null;
    nameInput.value = "";
    updateAuthUI();
    showModal("Kijelentkezés", "Sikeresen kijelentkeztél a munkamenetből.");
  }
});

diffSelect.addEventListener("change", () => {
  refreshMenuScreen();
});

async function saveGameState() {
  const serialized = gameModel.exportState();
  localStorage.setItem("train_simulator_save", serialized);

  if (!currentUser) {
    showModal(
        "Helyi mentés",
        "A játékállás elmentve a böngészőbe (szerveroldali mentéshez jelentkezz be)!",
    );
    return;
  }

  try {
    const res = await apiRequest("./api/state.php", {
      method: "POST",
      body: JSON.stringify({ stateJson: serialized }),
    });
    if (res.ok) {
      showModal("Mentés", "A játékállás a szerverre és helyileg is elmentve!");
    } else {
      showModal("Figyelmeztetés", res.data.error || "Szervermentés sikertelen, helyileg mentve.");
    }
  } catch {
    showModal("Offline mentés", "Szerver nem elérhető, a mentés helyileg megtörtént.");
  }
}

async function loadGameState(switchToGame = false) {
  if (currentUser) {
    try {
      const res = await apiRequest("./api/state.php", { method: "GET" });
      if (res.ok && res.data.stateJson && gameModel.importState(res.data.stateJson)) {
        localStorage.setItem("train_simulator_save", res.data.stateJson);
        hasRecordedScore = false;
        if (switchToGame) showGameScreen();
        showModal("Betöltés", "Szerveroldali játékállás sikeresen betöltve!");
        return;
      }
    } catch {
      //Hiba esetén fallback a localStorage-ra ok
    }
  }

  const savedData = localStorage.getItem("train_simulator_save");
  if (savedData && gameModel.importState(savedData)) {
    hasRecordedScore = false;
    if (switchToGame) showGameScreen();
    showModal("Betöltés", "Helyi játékállás sikeresen betöltve!");
  } else {
    showModal("Hiba", "Nincs elmentett játékállás vagy sérült a mentés!");
  }
}

startBtn.addEventListener("click", () => {
  const name = currentUser ? currentUser.username : nameInput.value.trim();
  if (!name) {
    nameInput.style.border = "2px solid #ef4444";
    return;
  }
  nameInput.style.border = "1px solid #4a5078";

  hasRecordedScore = false;
  gameModel.initLevel(diffSelect.value, name);
  showGameScreen();
});

menuLoadBtn.addEventListener("click", () => {
  loadGameState(true);
});

resumeStopBtn.addEventListener("click", () => {
  gameModel.isPaused = !gameModel.isPaused;
  resumeStopBtn.textContent = gameModel.isPaused ? "Folytatás" : "Szünet";
});

resetBtn.addEventListener("click", () => {
  hasRecordedScore = false;
  gameModel.initLevel(gameModel.currentLevelId, gameModel.playerName);
});

saveBtn.addEventListener("click", () => {
  saveGameState();
});

loadBtn.addEventListener("click", () => {
  loadGameState(false);
});

backToMenuBtn.addEventListener("click", async () => {
  gameScreen.classList.add("hidden");
  menuScreen.classList.remove("hidden");
  await refreshMenuScreen();
});

modalCloseBtn.addEventListener("click", () => {
  modalOverlay.classList.add("hidden");
});

function getCanvasCoordinates(e) {
  const rect = canvas.getBoundingClientRect();
  const scaleX = canvas.width / rect.width;
  const scaleY = canvas.height / rect.height;
  return {
    x: (e.clientX - rect.left) * scaleX,
    y: (e.clientY - rect.top) * scaleY,
  };
}

canvas.addEventListener("click", (e) => {
  if (gameModel.isPaused || gameModel.isGameOver || gameModel.isVictory) return;

  const { x, y } = getCanvasCoordinates(e);
  const { nodes, paths } = gameModel.levelConfig;

  for (const sw of gameModel.switches) {
    const node = nodes[sw.node];
    if (Math.hypot(x - node.x, y - node.y) <= 25) {
      gameModel.toggleSwitch(sw.id);
      return;
    }
  }

  for (const lamp of gameModel.lamps) {
    const path = paths.find((p) => p.id === lamp.path);
    const fn = nodes[path.from];
    const tn = nodes[path.to];
    const lx = fn.x + (tn.x - fn.x) * lamp.posRatio;
    const ly = fn.y + (tn.y - fn.y) * lamp.posRatio;

    if (Math.hypot(x - lx, y - ly) <= 25) {
      gameModel.toggleLamp(lamp.id);
      return;
    }
  }
});

canvas.addEventListener("contextmenu", (e) => {
  e.preventDefault();

  if (gameModel.isPaused || gameModel.isGameOver || gameModel.isVictory) return;

  const { x, y } = getCanvasCoordinates(e);

  for (const train of gameModel.trains) {
    if (Math.hypot(x - train.x, y - train.y) <= 28) {
      gameModel.toggleTrainBrake(train.id);
      return;
    }
  }
});

function showModal(title, msg) {
  modalTitle.textContent = title;
  modalMessage.textContent = msg;
  modalOverlay.classList.remove("hidden");
}

function showGameScreen() {
  menuScreen.classList.add("hidden");
  gameScreen.classList.remove("hidden");
  resumeStopBtn.textContent = "Szünet";
}

function gameLoop(timestamp) {
  if (!lastTimestamp) lastTimestamp = timestamp;
  const dt = Math.min((timestamp - lastTimestamp) / 1000, 0.1);
  lastTimestamp = timestamp;

  gameModel.update(dt);

  if (gameModel.isGameOver) {
    if (!hasRecordedScore) {
      hasRecordedScore = true;
      showModal(
          "Katasztrófa / Game Over",
          "Baleset történt a pályán (ütközés vagy kisiklás)! Próbáld újra.",
      );
    }
  } else if (gameModel.isVictory) {
    if (!hasRecordedScore) {
      hasRecordedScore = true;
      const mins = String(Math.floor(gameModel.elapsedTime / 60)).padStart(2, "0");
      const secs = String(Math.floor(gameModel.elapsedTime % 60)).padStart(2, "0");

      submitScore({
        name: gameModel.playerName,
        levelId: gameModel.currentLevelId,
        level: gameModel.levelConfig.name,
        time: `${mins}:${secs}`,
        rawTime: gameModel.elapsedTime,
        fails: gameModel.failCount,
        date: new Date().toLocaleDateString("hu-HU"),
      });

      showModal(
          "Sikeres küldetés!",
          `Minden szerelvény feldolgozva! Menetidő: ${mins}:${secs}, Hibapontok: ${gameModel.failCount}`,
      );
    }
  }

  renderHUD(gameScreen, gameModel);
  renderCanvas(ctx, gameModel);

  window.requestAnimationFrame(gameLoop);
}

await checkSession();
await refreshMenuScreen();
window.requestAnimationFrame(gameLoop)