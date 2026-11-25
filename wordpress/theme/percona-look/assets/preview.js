(function () {
  document.querySelectorAll(".post-body pre").forEach(function (pre) {
    var code = pre.querySelector("code");
    if (!code || code.classList.contains("language-mermaid") || pre.closest(".codebox")) {
      return;
    }
    var text = code.textContent.replace(/\n$/, "");
    var lines = text.split("\n");
    var langMatch = (code.className || "").match(/language-([\w-]+)/);
    var box = document.createElement("div");
    box.className = "codebox";

    var bar = document.createElement("div");
    bar.className = "codebox-bar";
    var label = document.createElement("span");
    label.textContent = langMatch ? langMatch[1] : "";
    var copy = document.createElement("button");
    copy.type = "button";
    copy.className = "codebox-copy";
    copy.textContent = "Copy";
    copy.addEventListener("click", function () {
      var done = function () {
        copy.textContent = "Copied";
        window.setTimeout(function () { copy.textContent = "Copy"; }, 1200);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done);
        return;
      }
      done();
    });
    bar.appendChild(label);
    bar.appendChild(copy);

    var body = document.createElement("div");
    body.className = "codebox-body";
    var nums = document.createElement("div");
    nums.className = "codebox-nums";
    nums.setAttribute("aria-hidden", "true");
    var codeLines = document.createElement("div");
    codeLines.className = "codebox-lines";
    lines.forEach(function (line, index) {
      var striped = index % 2 === 1;
      var num = document.createElement("span");
      num.textContent = String(index + 1);
      var row = document.createElement("span");
      row.textContent = line === "" ? " " : line;
      if (striped) {
        num.className = "is-striped";
        row.className = "is-striped";
      }
      nums.appendChild(num);
      codeLines.appendChild(row);
    });
    body.appendChild(nums);
    body.appendChild(codeLines);
    box.appendChild(bar);
    box.appendChild(body);
    pre.replaceWith(box);
  });
})();

(function () {
  var toggle = document.querySelector(".nav-toggle");
  if (toggle) {
    toggle.addEventListener("click", function () {
      var open = document.body.classList.toggle("nav-open");
      toggle.setAttribute("aria-expanded", open ? "true" : "false");
    });
  }

  var form = document.querySelector(".filters");
  if (!form) {
    return;
  }

  var author = form.querySelector("[name=percona_author]");
  var category = form.querySelector("[name=percona_category]");
  var search = form.querySelector("[name=q]");
  var cards = Array.prototype.slice.call(document.querySelectorAll("[data-card], [data-featured]"));
  var empty = document.querySelector(".filter-empty");

  function matches(node, authorValue, categoryValue, query) {
    var authors = (node.getAttribute("data-author") || "").toLowerCase().split("|");
    var categories = (node.getAttribute("data-category") || "").toLowerCase().split("|");
    var text = (node.getAttribute("data-text") || "").toLowerCase();
    var authorOk = !authorValue || authors.indexOf(authorValue) !== -1;
    var categoryOk = !categoryValue || categories.indexOf(categoryValue) !== -1;
    var queryOk = !query || text.indexOf(query) !== -1;
    return authorOk && categoryOk && queryOk;
  }

  function apply() {
    var authorValue = author ? author.value.trim().toLowerCase() : "";
    var categoryValue = category ? category.value.trim().toLowerCase() : "";
    var query = search ? search.value.trim().toLowerCase() : "";
    var visible = 0;
    cards.forEach(function (node) {
      var show = matches(node, authorValue, categoryValue, query);
      node.hidden = !show;
      if (show) {
        visible += 1;
      }
    });
    if (empty) {
      empty.hidden = visible !== 0;
    }
  }

  form.addEventListener("submit", function (event) {
    event.preventDefault();
    apply();
  });
  form.addEventListener("input", apply);
  form.addEventListener("change", apply);
  if ((author && author.value) || (category && category.value) || (search && search.value)) {
    apply();
  }
})();
