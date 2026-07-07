const CATEGORIES = {
  news: "Nouvelles et avis",
  events: "Activités et évènements",
  jobs: "Offres d'emploi"
};

const API = {
  config: "/api/config.php",
  feed: "/api/feed.php",
  subscribe: "/api/subscribe.php",
  preferences: "/api/preferences.php",
  unsubscribe: "/api/unsubscribe.php"
};

const state = {
  config: null,
  registration: null,
  subscription: null,
  deferredInstallPrompt: null,
  filter: "all",
  feedItems: [],
  preferences: ["news", "events", "jobs"]
};

const els = {};

document.addEventListener("DOMContentLoaded", init);

async function init() {
  bindElements();
  bindEvents();
  restorePreferences();
  updateInstallUi();
  updatePreferenceUi();

  await Promise.allSettled([
    loadConfig(),
    registerServiceWorker()
  ]);

  await refreshSubscriptionState();
  await loadFeed();
}

function bindElements() {
  [
    "pwaStatus",
    "refreshFeed",
    "installAppButton",
    "iosInstallButton",
    "iosDialog",
    "installStatus",
    "installDot",
    "notificationStatus",
    "notificationDot",
    "enableNotifications",
    "disableNotifications",
    "savePreferences",
    "preferencesStatus",
    "customPreferences",
    "feedGrid",
    "newsCount",
    "eventsCount",
    "jobsCount"
  ].forEach((id) => {
    els[id] = document.getElementById(id);
  });

  els.filterButtons = Array.from(document.querySelectorAll("[data-filter]"));
  els.presetInputs = Array.from(document.querySelectorAll("input[name='preferencePreset']"));
  els.categoryInputs = Array.from(document.querySelectorAll("#customPreferences input[type='checkbox']"));
}

function bindEvents() {
  window.addEventListener("beforeinstallprompt", (event) => {
    event.preventDefault();
    state.deferredInstallPrompt = event;
    updateInstallUi();
  });

  window.addEventListener("appinstalled", () => {
    state.deferredInstallPrompt = null;
    updateInstallUi("Application installée.");
  });

  els.installAppButton.addEventListener("click", installApp);
  els.iosInstallButton.addEventListener("click", () => els.iosDialog.showModal());
  els.enableNotifications.addEventListener("click", enableNotifications);
  els.disableNotifications.addEventListener("click", disableNotifications);
  els.savePreferences.addEventListener("click", savePreferences);
  els.refreshFeed.addEventListener("click", loadFeed);

  els.presetInputs.forEach((input) => {
    input.addEventListener("change", () => {
      applyPreset(input.value);
      updatePreferenceUi();
    });
  });

  els.categoryInputs.forEach((input) => {
    input.addEventListener("change", () => {
      state.preferences = selectedCustomPreferences();
      if (state.preferences.length === 0) {
        input.checked = true;
        state.preferences = selectedCustomPreferences();
      }
      setPreset("custom");
      persistPreferences();
      updatePreferenceUi();
    });
  });

  els.filterButtons.forEach((button) => {
    button.addEventListener("click", () => {
      state.filter = button.dataset.filter;
      els.filterButtons.forEach((item) => item.classList.toggle("active", item === button));
      renderFeed();
    });
  });
}

async function loadConfig() {
  try {
    const response = await fetch(API.config, { cache: "no-store" });
    state.config = await response.json();
  } catch (error) {
    setNotificationStatus("La configuration publique n'est pas disponible.", "error");
  }
}

async function registerServiceWorker() {
  if (!("serviceWorker" in navigator)) {
    setNotificationStatus("Ce navigateur ne supporte pas le service worker.", "error");
    return;
  }

  try {
    state.registration = await navigator.serviceWorker.register("/service-worker.js");
  } catch (error) {
    setNotificationStatus("Le service worker n'a pas pu être enregistré.", "error");
  }
}

async function refreshSubscriptionState() {
  if (!state.registration || !("PushManager" in window) || !("Notification" in window)) {
    setNotificationStatus("Les notifications push ne sont pas disponibles ici.", "error");
    return;
  }

  state.subscription = await state.registration.pushManager.getSubscription();

  if (Notification.permission === "denied") {
    setNotificationStatus("Permission refusée dans le navigateur.", "error");
    els.enableNotifications.disabled = true;
    els.disableNotifications.hidden = true;
    return;
  }

  if (state.subscription) {
    setNotificationStatus("Notifications activées.", "ok");
    els.enableNotifications.hidden = true;
    els.disableNotifications.hidden = false;
  } else {
    setNotificationStatus("Les notifications ne sont pas activées.", "pending");
    els.enableNotifications.hidden = false;
    els.disableNotifications.hidden = true;
  }
}

async function loadFeed() {
  els.refreshFeed.disabled = true;
  els.feedGrid.innerHTML = '<div class="empty-state">Chargement des derniers éléments.</div>';

  try {
    const response = await fetch(API.feed, { cache: "no-store" });
    const data = await response.json();
    if (!response.ok) {
      throw new Error(data.error || "Erreur de chargement.");
    }
    state.feedItems = Array.isArray(data.items) ? data.items : [];
    renderFeed();
    updateCounts();
  } catch (error) {
    els.feedGrid.innerHTML = '<div class="empty-state">Impossible de charger les éléments pour le moment.</div>';
    updateCounts();
  } finally {
    els.refreshFeed.disabled = false;
  }
}

function renderFeed() {
  const items = state.feedItems.filter((item) => state.filter === "all" || item.category === state.filter);

  if (items.length === 0) {
    els.feedGrid.innerHTML = '<div class="empty-state">Aucun élément dans cette catégorie.</div>';
    return;
  }

  els.feedGrid.innerHTML = items.map((item) => {
    const category = escapeHtml(CATEGORIES[item.category] || item.category);
    const title = escapeHtml(item.title || "Sans titre");
    const url = escapeAttribute(item.url || "#");
    const date = item.published_at ? formatDate(item.published_at) : "Date à confirmer";
    const badgeClass = escapeAttribute(item.category || "");

    return `
      <article class="feed-card">
        <span class="category-badge ${badgeClass}">${category}</span>
        <h3><a href="${url}" target="_blank" rel="noopener">${title}</a></h3>
        <div class="feed-meta">
          <span>${escapeHtml(date)}</span>
          <a href="${url}" target="_blank" rel="noopener">Ouvrir</a>
        </div>
      </article>
    `;
  }).join("");
}

function updateCounts() {
  const counts = { news: 0, events: 0, jobs: 0 };
  state.feedItems.forEach((item) => {
    if (counts[item.category] !== undefined) {
      counts[item.category] += 1;
    }
  });

  els.newsCount.textContent = countLabel(counts.news);
  els.eventsCount.textContent = countLabel(counts.events);
  els.jobsCount.textContent = countLabel(counts.jobs);
}

function countLabel(count) {
  return count === 1 ? "1 élément" : `${count} éléments`;
}

async function installApp() {
  if (!state.deferredInstallPrompt) {
    updateInstallUi("Installation non disponible dans ce navigateur.");
    return;
  }

  state.deferredInstallPrompt.prompt();
  await state.deferredInstallPrompt.userChoice;
  state.deferredInstallPrompt = null;
  updateInstallUi();
}

async function enableNotifications() {
  els.enableNotifications.disabled = true;

  try {
    if (!("Notification" in window) || !("PushManager" in window)) {
      throw new Error("Notifications push non disponibles dans ce navigateur.");
    }

    if (!state.config?.vapidPublicKey) {
      throw new Error("Clé VAPID publique manquante.");
    }

    if (!state.registration) {
      await registerServiceWorker();
    }

    if (!state.registration) {
      throw new Error("Service worker non disponible.");
    }

    const permission = await Notification.requestPermission();
    if (permission !== "granted") {
      setNotificationStatus(permission === "denied" ? "Permission refusée dans le navigateur." : "Permission non accordée.", "error");
      return;
    }

    state.subscription = await state.registration.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: urlBase64ToUint8Array(state.config.vapidPublicKey)
    });

    await postJson(API.subscribe, {
      subscription: state.subscription.toJSON(),
      preferences: state.preferences
    });

    setNotificationStatus("Notifications activées.", "ok");
    setPreferenceStatus("Préférences sauvegardées.");
  } catch (error) {
    setNotificationStatus(error.message || "Activation impossible.", "error");
  } finally {
    els.enableNotifications.disabled = false;
    await refreshSubscriptionState();
  }
}

async function disableNotifications() {
  els.disableNotifications.disabled = true;

  try {
    const payload = state.subscription ? { subscription: state.subscription.toJSON() } : {};
    if (state.subscription) {
      await state.subscription.unsubscribe();
    }
    await postJson(API.unsubscribe, payload);
    state.subscription = null;
    setNotificationStatus("Notifications désactivées.", "pending");
  } catch (error) {
    setNotificationStatus("Désactivation incomplète. Réessaie dans quelques instants.", "error");
  } finally {
    els.disableNotifications.disabled = false;
    await refreshSubscriptionState();
  }
}

async function savePreferences() {
  state.preferences = getSelectedPreferences();
  persistPreferences();
  updatePreferenceUi();

  if (!state.subscription) {
    setPreferenceStatus("Préférences enregistrées sur cet appareil.");
    return;
  }

  els.savePreferences.disabled = true;
  try {
    await postJson(API.preferences, {
      subscription: state.subscription.toJSON(),
      preferences: state.preferences
    });
    setPreferenceStatus("Préférences sauvegardées.");
  } catch (error) {
    setPreferenceStatus("Sauvegarde impossible pour le moment.", true);
  } finally {
    els.savePreferences.disabled = false;
  }
}

function applyPreset(value) {
  const map = {
    all: ["news", "events", "jobs"],
    news: ["news"],
    events: ["events"],
    jobs: ["jobs"]
  };

  state.preferences = map[value] || selectedCustomPreferences();
  persistPreferences();
}

function updatePreferenceUi() {
  const prefs = new Set(state.preferences);
  els.categoryInputs.forEach((input) => {
    input.checked = prefs.has(input.value);
  });

  const preset = presetForPreferences(state.preferences);
  setPreset(preset);
  els.customPreferences.toggleAttribute("hidden", preset !== "custom");
}

function presetForPreferences(preferences) {
  const normalized = [...preferences].sort().join(",");
  if (normalized === "events,jobs,news") return "all";
  if (normalized === "news") return "news";
  if (normalized === "events") return "events";
  if (normalized === "jobs") return "jobs";
  return "custom";
}

function setPreset(value) {
  els.presetInputs.forEach((input) => {
    input.checked = input.value === value;
  });
  els.customPreferences.toggleAttribute("hidden", value !== "custom");
}

function selectedCustomPreferences() {
  return els.categoryInputs.filter((input) => input.checked).map((input) => input.value);
}

function getSelectedPreferences() {
  const selectedPreset = els.presetInputs.find((input) => input.checked)?.value || "all";
  if (selectedPreset === "custom") {
    const custom = selectedCustomPreferences();
    return custom.length ? custom : ["news", "events", "jobs"];
  }
  const presets = {
    all: ["news", "events", "jobs"],
    news: ["news"],
    events: ["events"],
    jobs: ["jobs"]
  };
  return presets[selectedPreset] || ["news", "events", "jobs"];
}

function restorePreferences() {
  try {
    const stored = JSON.parse(localStorage.getItem("champlain.preferences") || "null");
    if (Array.isArray(stored) && stored.length > 0) {
      state.preferences = stored.filter((item) => CATEGORIES[item]);
    }
  } catch (error) {
    state.preferences = ["news", "events", "jobs"];
  }
}

function persistPreferences() {
  localStorage.setItem("champlain.preferences", JSON.stringify(state.preferences));
}

function updateInstallUi(message) {
  const standalone = isStandalone();
  const ios = isIos();
  els.pwaStatus.textContent = standalone ? "Installée" : "PWA";
  els.installDot.classList.toggle("ok", standalone);
  els.installDot.classList.toggle("error", false);

  if (standalone) {
    els.installStatus.textContent = message || "Application installée.";
    els.installAppButton.hidden = true;
    els.iosInstallButton.hidden = true;
    return;
  }

  if (ios) {
    els.installStatus.textContent = "Installation disponible depuis Safari.";
    els.installAppButton.hidden = true;
    els.iosInstallButton.hidden = false;
    return;
  }

  if (state.deferredInstallPrompt) {
    els.installStatus.textContent = message || "Installation disponible.";
    els.installAppButton.hidden = false;
    els.iosInstallButton.hidden = true;
    return;
  }

  els.installStatus.textContent = message || "L'option d'installation apparaitra lorsque le navigateur la proposera.";
  els.installAppButton.hidden = true;
  els.iosInstallButton.hidden = true;
}

function setNotificationStatus(message, type = "pending") {
  els.notificationStatus.textContent = message;
  els.notificationDot.classList.toggle("ok", type === "ok");
  els.notificationDot.classList.toggle("error", type === "error");
}

function setPreferenceStatus(message, isError = false) {
  els.preferencesStatus.textContent = message;
  els.preferencesStatus.style.color = isError ? "var(--red)" : "var(--muted)";
}

async function postJson(url, payload) {
  const response = await fetch(url, {
    method: "POST",
    headers: {
      "Content-Type": "application/json"
    },
    body: JSON.stringify(payload)
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || data.ok === false) {
    throw new Error(data.error || "Requête refusée.");
  }
  return data;
}

function isIos() {
  const platform = navigator.platform || "";
  const userAgent = navigator.userAgent || "";
  return /iPad|iPhone|iPod/.test(userAgent) || (platform === "MacIntel" && navigator.maxTouchPoints > 1);
}

function isStandalone() {
  return window.matchMedia("(display-mode: standalone)").matches || window.navigator.standalone === true;
}

function urlBase64ToUint8Array(base64String) {
  const padding = "=".repeat((4 - base64String.length % 4) % 4);
  const base64 = (base64String + padding).replace(/-/g, "+").replace(/_/g, "/");
  const rawData = window.atob(base64);
  return Uint8Array.from([...rawData].map((char) => char.charCodeAt(0)));
}

function formatDate(value) {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat("fr-CA", {
    dateStyle: "medium",
    timeStyle: value.includes("T") ? "short" : undefined
  }).format(date);
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function escapeAttribute(value) {
  return escapeHtml(value).replace(/`/g, "&#096;");
}
