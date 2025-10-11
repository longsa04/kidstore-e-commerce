(function () {
  function getNotificationElement() {
    let el = document.getElementById("notification");
    if (!el) {
      return null;
    }
    return el;
  }

  function buildJsonHeaders() {
    const headers = { "Content-Type": "application/json" };
    const token = window.KIDSTORE_CSRF_TOKEN;
    if (token) {
      const headerName = window.KIDSTORE_CSRF_HEADER || "X-Kidstore-CSRF";
      headers[headerName] = token;
    }
    return headers;
  }

  const PRODUCT_IMAGE_FALLBACK =
    "https://images.pexels.com/photos/45982/pexels-photo-45982.jpeg?auto=compress&cs=tinysrgb&w=600";
  const AUTH_PROMPT_MESSAGE = "Sign in to add this item";
  const AUTH_PROMPT_META = "Use the profile menu to log in or join.";
  function resolveProductImage(imageUrl) {
    if (!imageUrl || typeof imageUrl !== "string") {
      return PRODUCT_IMAGE_FALLBACK;
    }
    const trimmed = imageUrl.trim();
    if (trimmed === "") {
      return PRODUCT_IMAGE_FALLBACK;
    }
    if (/^(?:https?:)?\/\//i.test(trimmed)) {
      return trimmed;
    }
    const base = window.KIDSTORE_FRONT_PREFIX || "";
    return `${base}${trimmed.replace(/^\/+/, "")}`;
  }

  function showNotification(messageOrOptions, maybeIsError) {
    const el = getNotificationElement();
    if (!el) {
      return;
    }

    let message = "";
    let isError = Boolean(maybeIsError);
    let image = "";
    let hasImageFlag = false;
    let meta = "";

    if (typeof messageOrOptions === "object" && messageOrOptions !== null) {
      message = messageOrOptions.message || "";
      if (typeof messageOrOptions.isError === "boolean") {
        isError = messageOrOptions.isError;
      }
      if (Object.prototype.hasOwnProperty.call(messageOrOptions, "image")) {
        image = messageOrOptions.image;
        hasImageFlag = true;
      }
      meta = messageOrOptions.meta || "";
    } else {
      message = String(messageOrOptions ?? "");
    }

    if (!message) {
      message = isError ? "Something went wrong." : "Success!";
    }

    const resolvedImage = hasImageFlag ? resolveProductImage(image) : "";

    el.className = "notification-toast";
    if (isError) {
      el.classList.add("notification-toast--error");
    }
    if (hasImageFlag) {
      el.classList.add("notification-toast--with-image");
    }

    el.innerHTML = "";
    if (hasImageFlag) {
      const media = document.createElement("div");
      media.className = "notification-toast__media";
      const img = document.createElement("img");
      img.src = resolvedImage;
      img.alt = "";
      img.loading = "lazy";
      media.appendChild(img);
      el.appendChild(media);
    }

    const body = document.createElement("div");
    body.className = "notification-toast__body";
    const messageEl = document.createElement("p");
    messageEl.className = "notification-toast__message";
    messageEl.textContent = message;
    body.appendChild(messageEl);

    if (meta) {
      const metaEl = document.createElement("span");
      metaEl.className = "notification-toast__meta";
      metaEl.textContent = meta;
      body.appendChild(metaEl);
    }

    el.appendChild(body);

    el.classList.remove("show");
    // Force reflow so the animation retriggers even when the toast is shown rapidly.
    void el.offsetWidth; // eslint-disable-line no-unused-expressions
    el.classList.add("show");
    clearTimeout(el._kidstoreTimer);
    el._kidstoreTimer = setTimeout(() => {
      el.classList.remove("show");
    }, 3200);
  }

  function updateCartBadge(count) {
    const badge = document.querySelector(".cart-count");
    if (!badge) {
      return;
    }
    badge.textContent = count;
    badge.style.display = count > 0 ? "flex" : "none";
  }

  function initGlobalSearch() {
    const searchBar = document.getElementById("search-bar");
    if (!searchBar) {
      return;
    }

    const form = searchBar.querySelector("[data-search-form]");
    const input = searchBar.querySelector("[data-search-field]");
    const panel = searchBar.querySelector("[data-search-suggestions]");

    if (!form || !input || !panel) {
      return;
    }

    const basePrefix = window.KIDSTORE_FRONT_PREFIX || "";
    const formEndpoint = form.getAttribute("data-search-endpoint") || "";
    const endpoint =
      formEndpoint && formEndpoint.trim() !== ""
        ? formEndpoint
        : `${basePrefix}actions/search_everything.php`;

    const minimumChars = 2;
    let debounceTimer = 0;
    let activeController = null;
    let latestTerm = "";
    let lastPayload = null;

    function abortActiveRequest() {
      if (activeController) {
        activeController.abort();
        activeController = null;
      }
    }

    function resetPanel() {
      abortActiveRequest();
      panel.innerHTML = "";
      panel.hidden = true;
      panel.removeAttribute("data-state");
      lastPayload = null;
    }

    function setStatus(message) {
      panel.innerHTML = `<div class="search-suggestions__status">${message}</div>`;
      panel.hidden = false;
      panel.setAttribute("data-state", "status");
    }

    function createGroup(title) {
      const group = document.createElement("div");
      group.className = "search-suggestions__group";

      const heading = document.createElement("p");
      heading.className = "search-suggestions__heading";
      heading.textContent = title;
      group.appendChild(heading);

      const list = document.createElement("ul");
      list.className = "search-suggestions__list";
      group.appendChild(list);

      return { group, list };
    }

    function buildProductItem(product) {
      const li = document.createElement("li");
      li.className = "search-suggestions__item";

      const link = document.createElement("a");
      link.className = "search-suggestions__link";
      link.href = product.url || "#";

      const media = document.createElement("div");
      media.className = "search-suggestions__media";
      const img = document.createElement("img");
      img.src = product.image || PRODUCT_IMAGE_FALLBACK;
      img.alt = "";
      img.loading = "lazy";
      media.appendChild(img);
      link.appendChild(media);

      const body = document.createElement("div");
      body.className = "search-suggestions__body";

      const title = document.createElement("p");
      title.className = "search-suggestions__title";
      title.textContent = product.name || "Product";
      body.appendChild(title);

      const metaParts = [];
      if (product.price_formatted) {
        metaParts.push(product.price_formatted);
      }
      if (product.category_name) {
        metaParts.push(product.category_name);
      }
      if (metaParts.length > 0) {
        const meta = document.createElement("p");
        meta.className = "search-suggestions__meta";
        meta.textContent = metaParts.join(" | ");
        body.appendChild(meta);
      }

      if (product.excerpt) {
        const description = document.createElement("p");
        description.className = "search-suggestions__description";
        description.textContent = product.excerpt;
        body.appendChild(description);
      }

      link.appendChild(body);
      li.appendChild(link);
      return li;
    }

    function buildCategoryItem(category) {
      const li = document.createElement("li");
      li.className = "search-suggestions__item";

      const link = document.createElement("a");
      link.className = "search-suggestions__link";
      link.href = category.url || "#";

      const icon = document.createElement("div");
      icon.className = "search-suggestions__media";
      icon.innerHTML = '<i class="fas fa-layer-group" aria-hidden="true"></i>';
      link.appendChild(icon);

      const body = document.createElement("div");
      body.className = "search-suggestions__body";

      const title = document.createElement("p");
      title.className = "search-suggestions__title";
      title.textContent = category.name || "Category";
      body.appendChild(title);

      if (category.description) {
        const description = document.createElement("p");
        description.className = "search-suggestions__description";
        description.textContent = category.description;
        body.appendChild(description);
      }

      link.appendChild(body);
      li.appendChild(link);
      return li;
    }

    function buildSupportItem(article) {
      const li = document.createElement("li");
      li.className = "search-suggestions__item";

      const link = document.createElement("a");
      link.className = "search-suggestions__link";
      link.href = article.url || "#";

      const icon = document.createElement("div");
      icon.className = "search-suggestions__media";
      icon.innerHTML = '<i class="fas fa-info-circle" aria-hidden="true"></i>';
      link.appendChild(icon);

      const body = document.createElement("div");
      body.className = "search-suggestions__body";

      const title = document.createElement("p");
      title.className = "search-suggestions__title";
      title.textContent = article.title || "Help article";
      body.appendChild(title);

      if (article.description) {
        const description = document.createElement("p");
        description.className = "search-suggestions__description";
        description.textContent = article.description;
        body.appendChild(description);
      }

      link.appendChild(body);
      li.appendChild(link);
      return li;
    }

    function renderResults(payload) {
      const resultsObject =
        payload && typeof payload === "object" && payload.results
          ? payload.results
          : {};
      const termValue =
        payload && typeof payload.term === "string" ? payload.term : "";
      const metaObject =
        payload && typeof payload.meta === "object" && payload.meta !== null
          ? payload.meta
          : {};

      const products = Array.isArray(resultsObject.products)
        ? resultsObject.products
        : [];
      const categories = Array.isArray(resultsObject.categories)
        ? resultsObject.categories
        : [];
      const support = Array.isArray(resultsObject.support)
        ? resultsObject.support
        : [];
      const totalProducts =
        typeof metaObject.productCount === "number"
          ? metaObject.productCount
          : 0;

      panel.innerHTML = "";
      const fragment = document.createDocumentFragment();
      let hasContent = false;

      if (products.length > 0) {
        const { group, list } = createGroup("Products");
        products.forEach((product) => {
          list.appendChild(buildProductItem(product));
        });
        fragment.appendChild(group);
        hasContent = true;
      }

      if (categories.length > 0) {
        const { group, list } = createGroup("Categories");
        categories.forEach((category) => {
          list.appendChild(buildCategoryItem(category));
        });
        fragment.appendChild(group);
        hasContent = true;
      }

      if (support.length > 0) {
        const { group, list } = createGroup("Help & Info");
        support.forEach((article) => {
          list.appendChild(buildSupportItem(article));
        });
        fragment.appendChild(group);
        hasContent = true;
      }

      if (hasContent) {
        if (totalProducts > products.length) {
          const footer = document.createElement("div");
          footer.className = "search-suggestions__footer";
          const link = document.createElement("a");
          link.href = `${basePrefix}pages/shop.php?search=${encodeURIComponent(
            termValue
          )}`;
          link.innerHTML = `View all ${totalProducts} product matches <i class="fas fa-arrow-right" aria-hidden="true"></i>`;
          footer.appendChild(link);
          fragment.appendChild(footer);
        }
        panel.appendChild(fragment);
        panel.hidden = false;
        panel.setAttribute("data-state", "results");
        panel.scrollTop = 0;
      } else {
        setStatus("No matches yet. Try another keyword.");
      }
    }

    function fetchResults(term) {
      abortActiveRequest();
      activeController = typeof AbortController === "function" ? new AbortController() : null;
      const options = activeController ? { signal: activeController.signal } : {};
      const url = `${endpoint}?q=${encodeURIComponent(term)}`;

      return fetch(url, options)
        .then((response) => {
          if (!response.ok) {
            throw new Error("Network response was not ok");
          }
          return response.json();
        })
        .then((data) => {
          if (!data || data.success !== true) {
            throw new Error("Search failed");
          }
          lastPayload = data;
          renderResults(data);
        })
        .catch((error) => {
          if (error.name === "AbortError") {
            return;
          }
          setStatus("We could not complete the search. Try again.");
        })
        .finally(() => {
          activeController = null;
        });
    }

    function handleInput() {
      const value = input.value.trim();
      latestTerm = value;

      if (value.length < minimumChars) {
        resetPanel();
        if (value.length > 0) {
          setStatus("Keep typing to search.");
        }
        return;
      }

      setStatus("Searching...");

      clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(() => {
        fetchResults(value);
      }, 220);
    }

    input.addEventListener("input", handleInput);
    input.addEventListener("focus", () => {
      if (lastPayload && latestTerm.length >= minimumChars) {
        renderResults(lastPayload);
      } else if (input.value.trim().length > 0 && latestTerm.length < minimumChars) {
        setStatus("Keep typing to search.");
      }
    });

    input.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        resetPanel();
        input.blur();
      }
    });

    form.addEventListener("submit", () => {
      resetPanel();
    });

    document.addEventListener("click", (event) => {
      if (!searchBar.contains(event.target)) {
        panel.hidden = true;
      }
    });

    searchBar.addEventListener("transitionend", (event) => {
      if (event.propertyName === "max-height" && !searchBar.classList.contains("active")) {
        resetPanel();
        latestTerm = "";
      }
    });
  }

  function bindAddToCartButton(button) {
    if (!button || button.dataset.cartBound === "true") {
      return;
    }
    button.dataset.cartBound = "true";
    button.addEventListener("click", () => {
      if (!button.dataset.productId) {
        return;
      }

      if (button.hasAttribute("disabled")) {
        showNotification("This item is currently out of stock.", true);
        return;
      }

      const productId = button.dataset.productId;

      const originalLabel = button.innerHTML;
      button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
      button.disabled = true;

      const basePath = window.KIDSTORE_FRONT_PREFIX || "";
      fetch(`${basePath}actions/add_to_cart.php`, {
        method: "POST",
        headers: buildJsonHeaders(),
        body: JSON.stringify({
          productId: parseInt(productId, 10),
          quantity: 1,
        }),
      })
        .then((response) => response.json())
        .then((data) => {
          if (data && data.requiresAuth) {
            showNotification({
              message: data.message || AUTH_PROMPT_MESSAGE,
              meta: data.meta || AUTH_PROMPT_META,
              isError: true,
            });
            button.innerHTML = originalLabel;
            return;
          }
          if (data.success) {
            updateCartBadge(data.cartCount || 0);
            const product = data.product || {};
            const metaParts = [];
            if (typeof product.price === "number") {
              metaParts.push(`$${product.price.toFixed(2)}`);
            }
            if (
              typeof data.itemQuantity === "number" &&
              data.itemQuantity > 0
            ) {
              metaParts.push(`In cart: ${data.itemQuantity}`);
            }
            showNotification({
              message: data.message || "Added to cart",
              image: product.image,
              meta: metaParts.join(" | "),
            });
            button.innerHTML = '<i class="fas fa-check"></i> Added';
            button.style.background =
              "linear-gradient(135deg, #4caf50, #43a047)";
          } else if (data.requiresAuth) {
            const metaMessage =
              data.metaMessage ||
              "Log in or create an account from the menu to continue.";
            showNotification({
              message:
                data.message ||
                "Please log in or sign up to add items to your cart.",
              meta: metaMessage,
              isError: true,
            });
            button.innerHTML = originalLabel;
          } else {
            showNotification(data.message || "Unable to add to cart", true);
            button.innerHTML = originalLabel;
          }
        })
        .catch(() => {
          showNotification("Something went wrong. Please try again.", true);
          button.innerHTML = originalLabel;
        })
        .finally(() => {
          setTimeout(() => {
            button.innerHTML = originalLabel;
            button.style.background = "";
            button.disabled = false;
          }, 1800);
        });
    });
  }

  function setupAddToCartButtons() {
    document
      .querySelectorAll(".add-to-cart[data-product-id]")
      .forEach(bindAddToCartButton);
  }

  document.addEventListener("DOMContentLoaded", function () {
    initGlobalSearch();
    setupAddToCartButtons();

    const scrollToTopButton = document.querySelector(".scroll-to-top");
    if (scrollToTopButton) {
      window.addEventListener("scroll", function () {
        if (window.scrollY > 200) {
          scrollToTopButton.style.display = "block";
        } else {
          scrollToTopButton.style.display = "none";
        }
      });
      scrollToTopButton.addEventListener("click", function () {
        window.scrollTo({ top: 0, behavior: "smooth" });
      });
    }
  });

  window.kidstoreShowNotification = showNotification;
  window.kidstoreUpdateCartBadge = updateCartBadge;
  window.kidstoreSetupAddToCartButtons = setupAddToCartButtons;
  window.kidstoreBuildJsonHeaders = buildJsonHeaders;
})();




