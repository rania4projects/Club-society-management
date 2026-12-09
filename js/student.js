/* =====================================================================
   student.js — Student pages (dashboard, clubs, events,
   announcements, memberships). Data comes from php/student/*.php
   ===================================================================== */
(() => {
  const esc = Util.esc;

  /** Sends a membership request (used by Clubs and My Memberships). */
  const requestMembership = clubId =>
    Api.post("student/clubs.php", { action: "request", clubId });

  /** Runs a request from a button: disables it, shows the message, redraws. */
  const runAction = (button, request, draw) => {
    Util.busy(button, true);

    request
      .then(response => {
        Util.msg(response.message);
        draw();
      })
      .catch(error => {
        Util.fail(error);
        Util.busy(button, false);
      });
  };

  Pages["student-dashboard"] = () => {
    const user = Auth.me();
    if (user) Util.text("#hello", `Hello, ${user.name}!`);

    const labels = ["Available Clubs", "Upcoming Events", "My Memberships", "Announcements"];
    UI.render("#statsRoot", UI.StatGrid, {
      loading: true,
      items: labels.map(label => ({ label, value: 0 }))
    });

    Api.get("student/clubs.php", { action: "dashboard" })
      .then(({ data }) => {
        Util.text("#hello", `Hello, ${data.user.name}!`);

        UI.render("#statsRoot", UI.StatGrid, {
          items: [
            { label: labels[0], value: data.clubs },
            { label: labels[1], value: data.events },
            { label: labels[2], value: data.memberships },
            { label: labels[3], value: data.announcements }
          ]
        });

        UI.render("#upcomingRoot", UI.UpcomingEvents, { events: data.upcoming || [] });
        UI.render("#latestRoot", UI.LatestAnnouncements, { announcements: data.latest || [] });
      })
      .catch(error => Util.fail(error));
  };

  Pages["student-clubs"] = () => {
    let query = "";

    const clubCard = club => {
      const membership = club.membership;
      let action = "";

      if (!membership) {
        action = `<button class="btn" data-act="request" data-id="${club.id}">Request to Join</button>`;
      } else if (membership.status === "pending") {
        action = `
          <span>${Util.badge("pending")}</span>
          <button class="btn secondary" data-act="cancel" data-id="${membership.id}">Cancel Request</button>
        `;
      } else if (membership.status === "approved") {
        action = Util.badge("approved");
      } else {
        action = `
          ${Util.badge("rejected")}
          <button class="btn" data-act="request" data-id="${club.id}">Request Again</button>
        `;
      }

      return `
        <article class="card club-item">
          ${club.logo ? `<img class="club-logo" src="${esc(Util.file(club.logo))}" alt="${esc(club.name)} logo">` : ""}
          <h2>${esc(club.name)}</h2>
          <p>${esc(club.description || "")}</p>
          <p class="muted">
            ${club.memberCount} approved members
            ${club.location ? ` · ${esc(club.location)}` : ""}
          </p>
          <div class="actions">${action}</div>
        </article>
      `;
    };

    const draw = () =>
      Api.get("student/clubs.php", { action: "list", q: query })
        .then(({ data }) => {
          const clubs = data.clubs || [];

          Util.html("#clubsList", clubs.length
            ? clubs.map(clubCard).join("")
            : `<div class="empty-state">${query ? "No clubs match your search." : "No approved clubs are available yet."}</div>`);
        })
        .catch(error => {
          Util.html("#clubsList", `<div class="empty-state">Could not load clubs.</div>`);
          Util.fail(error);
        });

    delegate("#clubsList", "click", "[data-act]", (event, button) => {
      const id = Util.did(button);

      if (button.dataset.act === "request") {
        runAction(button, requestMembership(id), draw);
      }

      if (button.dataset.act === "cancel") {
        runAction(button, Api.post("student/clubs.php", { action: "cancel", id }), draw);
      }
    });

    // Search by name or description on the server (with a short delay while typing).
    const search = qs(".search-input");
    let timer = null;

    search?.addEventListener("input", () => {
      clearTimeout(timer);
      timer = setTimeout(() => {
        query = search.value.trim();
        draw();
      }, 300);
    });

    Util.loadingBox("#clubsList");
    draw();
  };

  Pages["student-memberships"] = () => {
    const actionButton = membership => {
      if (membership.status === "approved") {
        return `<button class="btn danger" data-act="leave" data-id="${membership.id}">Leave Club</button>`;
      }
      if (membership.status === "pending") {
        return `<button class="btn secondary" data-act="cancel" data-id="${membership.id}">Cancel Request</button>`;
      }
      if (membership.clubStatus === "active") {
        return `<button class="btn" data-act="request" data-id="${membership.clubId}">Request Again</button>`;
      }
      return "";
    };

    const draw = () =>
      Api.get("student/memberships.php")
        .then(({ data }) => {
          const list = data.memberships || [];

          Util.html("#membershipsList", list.length
            ? list.map(membership => `
                <article class="card membership-item">
                  <h2>${esc(membership.clubName || "Club")}</h2>
                  <p class="muted">Join date: ${esc(membership.joinDate)}</p>
                  <p>${Util.badge(membership.status)}</p>
                  <div class="actions">${actionButton(membership)}</div>
                </article>
              `).join("")
            : `<div class="empty-state">No memberships yet.</div>`);
        })
        .catch(error => {
          Util.html("#membershipsList", `<div class="empty-state">Could not load memberships.</div>`);
          Util.fail(error);
        });

    delegate("#membershipsList", "click", "[data-act]", (event, button) => {
      const action = button.dataset.act;
      const id = Util.did(button);

      if (action === "leave" || action === "cancel") {
        const question = action === "leave"
          ? "Are you sure you want to leave this club?"
          : "Cancel this membership request?";

        if (!confirm(question)) return;

        runAction(button, Api.post("student/memberships.php", { action, id }), draw);
      }

      if (action === "request") {
        runAction(button, requestMembership(id), draw);
      }
    });

    Util.loadingBox("#membershipsList");
    draw();
  };

  Pages["student-events"] = () => {
    const actionFor = (event, registrationEnabled) => {
      const full = event.capacity && event.registrations >= Number(event.capacity);

      if (event.myStatus) {
        return `${Util.badge(event.myStatus)} <button class="btn secondary" disabled>Registered</button>`;
      }
      if (event.status !== "upcoming") {
        return `<span class="muted">Registration unavailable.</span>`;
      }
      if (!registrationEnabled) {
        return `<span class="muted">Registration is currently disabled.</span>`;
      }
      if (full) {
        return `<span class="muted">Event is full.</span>`;
      }
      return `<button class="btn" data-act="register" data-id="${event.id}">Register</button>`;
    };

    const draw = () =>
      Api.get("student/events.php", { action: "list" })
        .then(({ data }) => {
          const events = data.events || [];

          Util.html("#eventsList", events.length
            ? events.map(event => `
                <article class="card event-item">
                  <h2>${esc(event.title)}</h2>
                  <p class="muted">
                    ${esc(event.clubName)} · ${esc(event.date)}${event.time ? ` · ${esc(event.time)}` : ""}
                    · ${esc(event.location || "-")}
                  </p>
                  <p>${esc(event.description || "")}</p>
                  <p>
                    ${Util.badge(event.status)}
                    ${event.registrations}${event.capacity ? `/${event.capacity}` : ""} registered
                  </p>
                  <div class="actions">${actionFor(event, data.registrationEnabled)}</div>
                </article>
              `).join("")
            : `<div class="empty-state">No events are available yet.</div>`);

          Util.refreshSearch();
        })
        .catch(error => {
          Util.html("#eventsList", `<div class="empty-state">Could not load events.</div>`);
          Util.fail(error);
        });

    delegate("#eventsList", "click", '[data-act="register"]', (event, button) => {
      Util.busy(button, true);

      Api.post("student/events.php", { action: "register", id: Util.did(button) })
        .then(response => {
          Util.msg(response.message);
          draw();
        })
        .catch(error => {
          Util.fail(error);
          draw();
        });
    });

    Util.loadingBox("#eventsList");
    draw();
  };

  Pages["student-announcements"] = () => {
    Api.get("student/clubs.php", { action: "announcements" })
      .then(({ data }) => {
        UI.render("#announcementsRoot", UI.AnnouncementsFeed, {
          announcements: data.announcements || []
        });
      })
      .catch(() => {
        Util.html("#announcementsRoot", `<div class="empty-state">Could not load announcements.</div>`);
      });
  };
})();
