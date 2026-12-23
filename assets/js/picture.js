// SPDX-License-Identifier: AGPL-3.0-or-later
"use strict";
(() => {
  // src/admin/picture.ts
  document.addEventListener("click", ({ target }) => {
    const button = target instanceof Element ? target.closest("[data-wp-seo-picture]") : null;
    const field = document.getElementById(button?.dataset.wpSeoPicture ?? "");
    if (button === null || !(field instanceof HTMLInputElement)) {
      return;
    }
    const library = window.wp.media({ title: button.textContent, library: { type: "image" }, multiple: false });
    library.on("select", () => {
      field.value = library.state().get("selection").first().get("url");
      field.dispatchEvent(new Event("change", { bubbles: true }));
      field.focus();
    });
    library.open();
  });
})();
