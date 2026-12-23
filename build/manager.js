(() => {
  // src/manager/index.jsx
  var { useState, useEffect, useCallback, useMemo, useRef, render, Fragment } = wp.element, { __, _n, sprintf } = wp.i18n, apiFetch = wp.apiFetch, DATA = window.pixelpupData || {}, PRO = !1, PRO_ON = PRO && !(DATA.license && DATA.license.locked), NUMBER = new Intl.NumberFormat(DATA.locale || void 0), fmt = (n) => NUMBER.format(n), MANAGE = DATA.manage !== !1, PER_PAGE = 60, api = (path, method = "GET", data) => apiFetch({ path: "/pixelpup/v1" + path, method, data });
  async function fingerprint(file) {
    if (!window.crypto || !window.crypto.subtle || file.size > 150 * 1024 * 1024)
      return null;
    let buf = await file.arrayBuffer(), digest = await window.crypto.subtle.digest("SHA-256", buf);
    return Array.from(new Uint8Array(digest)).map((b) => b.toString(16).padStart(2, "0")).join("");
  }
  function xhrUpload(file, folder, onProgress, srcHash, keepSize) {
    return new Promise((resolve, reject) => {
      let xhr = new XMLHttpRequest();
      xhr.open("POST", DATA.upload), xhr.timeout = 900 * 1e3, xhr.setRequestHeader("X-WP-Nonce", DATA.nonce), xhr.upload.onprogress = (e) => e.lengthComputable && onProgress(e.loaded);
      let fail = (message, retry) => {
        let err = new Error(message);
        err.retry = retry, reject(err);
      };
      xhr.onload = () => {
        let body = {};
        try {
          body = JSON.parse(xhr.responseText);
        } catch {
        }
        if (xhr.status >= 200 && xhr.status < 300)
          onProgress(file.size), resolve(body);
        else {
          let code = sprintf(
            /* translators: %s: HTTP status code, like 504 */
            __("HTTP %s", "pixelotter"),
            xhr.status
          );
          fail((body.message || __("The server refused the file.", "pixelotter")) + " (" + code + ")", xhr.status >= 500 || xhr.status === 408 || xhr.status === 429);
        }
      }, xhr.onerror = () => fail(__("No answer from the server (connection interrupted).", "pixelotter"), !0), xhr.ontimeout = () => fail(__("No answer from the server (timed out).", "pixelotter"), !0);
      let form = new FormData();
      form.append("file", file), folder && form.append("pixelpup_folder", String(folder)), srcHash && form.append("pixelpup_src", srcHash), keepSize && form.append("pixelpup_keep_size", "1"), DATA.defer && form.append("pixelpup_defer", "1"), xhr.send(form);
    });
  }
  var sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  function duration(seconds) {
    let s = Math.max(5, Math.ceil(seconds / 5) * 5);
    return s >= 3600 ? sprintf(
      /* translators: 1: hours, 2: minutes */
      __("%1$s h %2$s min", "pixelotter"),
      Math.floor(s / 3600),
      String(Math.floor(s % 3600 / 60)).padStart(2, "0")
    ) : s >= 60 ? sprintf(
      /* translators: 1: minutes, 2: seconds */
      __("%1$s min %2$s s", "pixelotter"),
      Math.floor(s / 60),
      String(s % 60).padStart(2, "0")
    ) : sprintf(
      /* translators: %s: seconds */
      __("%s s", "pixelotter"),
      s
    );
  }
  function bytesLabel(bytes) {
    let one = new Intl.NumberFormat(DATA.locale || void 0, { maximumFractionDigits: 1 });
    return bytes >= 1024 * 1024 * 1024 ? sprintf(
      /* translators: %s: size in gigabytes */
      __("%s GB", "pixelotter"),
      one.format(bytes / 1073741824)
    ) : bytes >= 1024 * 1024 ? sprintf(
      /* translators: %s: size in megabytes */
      __("%s MB", "pixelotter"),
      one.format(bytes / 1048576)
    ) : bytes >= 1024 ? sprintf(
      /* translators: %s: size in kilobytes */
      __("%s KB", "pixelotter"),
      one.format(bytes / 1024)
    ) : sprintf(
      /* translators: %s: size in bytes */
      __("%s B", "pixelotter"),
      fmt(bytes)
    );
  }
  function ProgressBar({ label, detail, value }) {
    let known = typeof value == "number", clock = useRef({ label, t: Date.now() });
    clock.current.label !== label && (clock.current = { label, t: Date.now() });
    let elapsed = (Date.now() - clock.current.t) / 1e3, left = known && value >= 3 && value < 100 && elapsed >= 4 ? elapsed * (100 - value) / value : null;
    return /* @__PURE__ */ wp.element.createElement("div", { className: "pp-progress", role: "status" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-progress-line" }, /* @__PURE__ */ wp.element.createElement("strong", null, label), /* @__PURE__ */ wp.element.createElement("span", null, detail, known ? " \xB7 " + Math.round(value) + " %" : "", left !== null && " \xB7 " + sprintf(
      /* translators: %s: remaining time, like "2 min 10 s" */
      __("about %s left", "pixelotter"),
      duration(left)
    ))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-bar", role: "progressbar", "aria-valuemin": "0", "aria-valuemax": "100", "aria-valuenow": known ? Math.round(value) : void 0, "aria-label": label }, /* @__PURE__ */ wp.element.createElement("span", { className: known ? "" : "indeterminate", style: known ? { inlineSize: Math.min(100, Math.max(0, value)) + "%" } : void 0 })), left !== null && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-progress-note" }, __("Estimate only: it varies with your connection and your hosting.", "pixelotter")));
  }
  function FolderIcon({ color, dashed }) {
    return /* @__PURE__ */ wp.element.createElement("svg", { width: "18", height: "18", viewBox: "0 0 24 24", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement(
      "path",
      {
        d: "M3 7 H10 L12 9 H21 V19 H3 Z",
        fill: dashed ? "none" : color || "#3B6FD4",
        stroke: dashed ? "#5B6475" : "none",
        strokeWidth: "2",
        strokeDasharray: dashed ? "3 3" : void 0,
        strokeLinejoin: "round"
      }
    ));
  }
  function Dialog({ title, children, onClose }) {
    return useEffect(() => {
      let onKey = (e) => e.key === "Escape" && onClose();
      return document.addEventListener("keydown", onKey), () => document.removeEventListener("keydown", onKey);
    }, [onClose]), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-overlay", onClick: onClose }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog", role: "dialog", "aria-modal": "true", "aria-label": title, onClick: (e) => e.stopPropagation() }, /* @__PURE__ */ wp.element.createElement("h2", null, title), children));
  }
  function FolderPicker({ folders, value, onChange, rootLabel, exclude }) {
    let rows = [], walk = (parent, depth) => folders.filter((f) => f.parent === parent && f.id !== exclude).forEach((f) => {
      rows.push({ f, depth }), walk(f.id, depth + 1);
    });
    return walk(0, 0), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-picker", role: "listbox" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", role: "option", "aria-selected": value === 0, className: value === 0 ? "on" : "", onClick: () => onChange(0) }, rootLabel), rows.map(({ f, depth }) => /* @__PURE__ */ wp.element.createElement(
      "button",
      {
        key: f.id,
        type: "button",
        role: "option",
        "aria-selected": value === f.id,
        className: value === f.id ? "on" : "",
        style: { paddingInlineStart: 12 + depth * 20 },
        onClick: () => onChange(f.id)
      },
      /* @__PURE__ */ wp.element.createElement(FolderIcon, { color: f.color }),
      " ",
      f.name
    )));
  }
  function Tree({ folders, current, open, setOpen, onSelect, onDropMedia, onReorder, counts, dupExtra, unusedCount }) {
    let [over, setOver] = useState(null), [line, setLine] = useState(null), [dragId, setDragId] = useState(0), isFolderDrag = (e) => Array.prototype.indexOf.call(e.dataTransfer.types, "text/pixelpup-folder") !== -1, inside = (id, ancestor) => {
      let cur = folders.find((f) => f.id === id), guard = 0;
      for (; cur && guard++ < 50; ) {
        if (cur.id === ancestor)
          return !0;
        cur = folders.find((f) => f.id === cur.parent);
      }
      return !1;
    }, drop = (e, target) => {
      e.preventDefault(), setOver(null);
      let ids = [];
      try {
        ids = JSON.parse(e.dataTransfer.getData("text/pixelpup"));
      } catch {
        return;
      }
      ids.length && onDropMedia(ids, target);
    }, dnd = (key, target) => ({
      onDragOver: (e) => {
        if (isFolderDrag(e)) {
          if (key === "none" || key === "dup" || key === "unused" || target && inside(target, dragId))
            return;
          if (e.preventDefault(), key === "all") {
            setLine({ key, pos: "inside" });
            return;
          }
          let r = e.currentTarget.getBoundingClientRect(), y = (e.clientY - r.top) / r.height;
          setLine({ key, pos: y < 0.25 ? "before" : y > 0.75 ? "after" : "inside" });
          return;
        }
        e.preventDefault(), setOver(key);
      },
      onDragLeave: () => {
        setOver(null), setLine(null);
      },
      onDrop: (e) => {
        if (isFolderDrag(e)) {
          e.preventDefault();
          let pos = line && line.key === key ? line.pos : "inside";
          setLine(null);
          let dragged = parseInt(e.dataTransfer.getData("text/pixelpup-folder"), 10);
          dragged && dragged !== target && !inside(target, dragged) && onReorder(dragged, target, pos);
          return;
        }
        drop(e, target);
      }
    }), row = (key, active, label, count, icon, depth, toggle, target) => /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        key,
        className: "pp-row" + (active ? " on" : "") + (over === key ? " drop" : "") + (line && line.key === key ? " " + line.pos : ""),
        draggable: key !== "all" && key !== "none" && key !== "dup" && key !== "unused",
        onDragStart: (e) => {
          setDragId(target), e.dataTransfer.setData("text/pixelpup-folder", String(target)), e.dataTransfer.effectAllowed = "move";
        },
        onDragEnd: () => {
          setLine(null), setDragId(0);
        },
        ...dnd(key, target),
        style: { paddingInlineStart: 8 + depth * 24 }
      },
      toggle,
      /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-row-main", "aria-current": active ? "true" : void 0, onClick: () => onSelect(key === "all" ? { kind: "all" } : key === "none" ? { kind: "none" } : key === "dup" ? { kind: "duplicates" } : key === "unused" ? { kind: "unused" } : { kind: "folder", id: target }) }, icon, /* @__PURE__ */ wp.element.createElement("span", { className: "pp-row-name" }, label), count != null && /* @__PURE__ */ wp.element.createElement("span", { className: "pp-count" }, fmt(count)))
    ), nodes = [], walk = (parent, depth) => folders.filter((f) => f.parent === parent).forEach((f) => {
      let kids = folders.some((k) => k.parent === f.id), isOpen = open.has(f.id), toggle = kids ? /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-toggle", "aria-label": __(isOpen ? "Collapse" : "Expand", "pixelotter"), "aria-expanded": isOpen, onClick: () => setOpen((s) => {
        let n = new Set(s);
        return n.has(f.id) ? n.delete(f.id) : n.add(f.id), n;
      }) }, /* @__PURE__ */ wp.element.createElement("svg", { width: "14", height: "14", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "3", strokeLinecap: "round", className: isOpen ? "open" : "", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement("path", { d: "M9 6 L15 12 L9 18" }))) : /* @__PURE__ */ wp.element.createElement("span", { className: "pp-toggle-gap" });
      nodes.push(row("f" + f.id, current.kind === "folder" && current.id === f.id, f.name, f.total, /* @__PURE__ */ wp.element.createElement(FolderIcon, { color: f.color }), depth, toggle, f.id)), kids && isOpen && walk(f.id, depth + 1);
    });
    return walk(0, 0), /* @__PURE__ */ wp.element.createElement("nav", { className: "pp-tree", "aria-label": __("Folders", "pixelotter") }, row("all", current.kind === "all", __("All media", "pixelotter"), counts.all, /* @__PURE__ */ wp.element.createElement("svg", { width: "18", height: "18", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2", strokeLinejoin: "round", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement("rect", { x: "3", y: "5", width: "18", height: "14", rx: "2" }), /* @__PURE__ */ wp.element.createElement("path", { d: "M3 15 L8 10 L13 15 L16 12 L21 17" })), 0, null, 0), row("none", current.kind === "none", __("Unfiled", "pixelotter"), counts.unfiled, /* @__PURE__ */ wp.element.createElement(FolderIcon, { dashed: !0 }), 0, null, 0), !1, !1, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-sep" }), nodes);
  }
  var OPT_TYPES = ["image/jpeg", "image/png", "image/webp"], OPT_KEY = "pixelpup_optimize", OPT_SIZES = [0, 3840, 2560, 1920, 1600, 1280, 1024], hasAvif = !!(DATA.avif && DATA.avif.upload && DATA.avif.thumbs), showAvif = !!(DATA.avif && DATA.avif.upload), canWebp = (() => {
    try {
      return document.createElement("canvas").toDataURL("image/webp").indexOf("data:image/webp") === 0;
    } catch {
      return !1;
    }
  })();
  function loadOpt() {
    try {
      let o = JSON.parse(window.localStorage.getItem(OPT_KEY));
      if (o)
        return { format: o.format === "avif" && hasAvif ? "avif" : o.format === "webp" && canWebp ? "webp" : "keep", quality: Math.min(100, Math.max(40, parseInt(o.quality, 10) || 80)), qa: Math.min(100, Math.max(20, parseInt(o.qa, 10) || 60)), max: OPT_SIZES.indexOf(o.max) !== -1 ? o.max : 2560 };
    } catch {
    }
    return { format: canWebp ? "webp" : "keep", quality: 80, qa: 60, max: 2560 };
  }
  async function encodeImage(file, opt) {
    let bmp;
    try {
      bmp = await createImageBitmap(file, { imageOrientation: "from-image" });
    } catch {
      return null;
    }
    let w = bmp.width, h = bmp.height, longest = Math.max(w, h);
    opt.max && longest > opt.max && (w = Math.round(w * opt.max / longest), h = Math.round(h * opt.max / longest));
    let canvas = document.createElement("canvas");
    canvas.width = w, canvas.height = h;
    let ctx = canvas.getContext("2d");
    if (ctx.imageSmoothingQuality = "high", ctx.drawImage(bmp, 0, 0, w, h), bmp.close && bmp.close(), opt.format === "avif")
      try {
        let buf = await (await import(DATA.avif.url + "avif-encoder.js")).encodeAvif(ctx.getImageData(0, 0, w, h), opt.qa, 8);
        return { blob: new Blob([buf], { type: "image/avif" }), width: w, height: h, type: "image/avif" };
      } catch {
        return null;
      }
    let type = opt.format === "webp" ? "image/webp" : file.type, blob = await new Promise((resolve) => canvas.toBlob(resolve, type, type === "image/png" ? void 0 : opt.quality / 100));
    return !blob || blob.type !== type ? null : { blob, width: w, height: h, type };
  }
  async function optimizeFile(file, opt) {
    if (OPT_TYPES.indexOf(file.type) === -1)
      return file;
    let r = await encodeImage(file, opt);
    if (!r || r.blob.size >= file.size)
      return file;
    let name = r.type === file.type ? file.name : file.name.replace(/\.[^.]+$/, "") + (r.type === "image/avif" ? ".avif" : ".webp");
    return new File([r.blob], name, { type: r.type, lastModified: file.lastModified });
  }
  function OptimizeDialog({ files, existing, onCancel, onSkip, onConfirm }) {
    let images = useMemo(() => files.filter((f) => OPT_TYPES.indexOf(f.type) !== -1), [files]), imagesBytes = images.reduce((n, f) => n + f.size, 0), [opt, setOpt] = useState(() => existing ? { ...loadOpt(), format: files[0].type === "image/png" && canWebp ? "webp" : "keep" } : loadOpt()), [idx, setIdx] = useState(0), [pos, setPos] = useState(50), [orig, setOrig] = useState(""), [res, setRes] = useState(null), [busy, setBusy] = useState(!0), file = images[idx], png = file.type === "image/png" && opt.format === "keep", frame = useRef(null), [view, setView] = useState({ z: 1, x: 0, y: 0 }), [box, setBox] = useState({ w: 1, h: 1 }), [nat, setNat] = useState({ w: 0, h: 0 }), drag = useRef(null), maxZ = (() => {
      let ref = res ? res.width : nat.w, fitW = nat.w ? Math.min(box.w, box.h * nat.w / nat.h) : box.w;
      return Math.max(4, ref / (fitW || 1) * 4);
    })(), pxZ = (() => {
      let ref = res ? res.width : nat.w, fitW = nat.w ? Math.min(box.w, box.h * nat.w / nat.h) : box.w;
      return ref && fitW ? ref / fitW : 1;
    })(), zoomTo = (nz, cx, cy) => setView((v) => {
      let z = Math.min(maxZ, Math.max(1, nz)), px = cx === void 0 ? box.w / 2 : cx, py = cy === void 0 ? box.h / 2 : cy;
      return z === 1 ? { z: 1, x: 0, y: 0 } : { z, x: px - (px - v.x) * (z / v.z), y: py - (py - v.y) * (z / v.z) };
    });
    useEffect(() => {
      setView({ z: 1, x: 0, y: 0 });
    }, [file]), useEffect(() => {
      let el = frame.current;
      if (!el)
        return;
      let measure = () => setBox({ w: el.clientWidth, h: el.clientHeight });
      measure();
      let ro = new ResizeObserver(measure);
      ro.observe(el);
      let wheel = (e) => {
        e.preventDefault();
        let r = el.getBoundingClientRect();
        zoomRef.current(e.deltaY < 0 ? 1.25 : 0.8, e.clientX - r.left, e.clientY - r.top);
      };
      return el.addEventListener("wheel", wheel, { passive: !1 }), () => {
        ro.disconnect(), el.removeEventListener("wheel", wheel);
      };
    }, []);
    let zoomRef = useRef(null);
    zoomRef.current = (factor, cx, cy) => setView((v) => {
      let z = Math.min(maxZ, Math.max(1, v.z * factor));
      return z === 1 ? { z: 1, x: 0, y: 0 } : { z, x: cx - (cx - v.x) * (z / v.z), y: cy - (cy - v.y) * (z / v.z) };
    });
    let onDown = (e) => {
      view.z > 1 && (drag.current = { sx: e.clientX, sy: e.clientY, x: view.x, y: view.y }, e.currentTarget.setPointerCapture(e.pointerId));
    }, onMove = (e) => {
      drag.current && setView((v) => ({ ...v, x: drag.current.x + e.clientX - drag.current.sx, y: drag.current.y + e.clientY - drag.current.sy }));
    }, onUp = () => {
      drag.current = null;
    }, layer = { transform: "translate(" + view.x + "px," + view.y + "px) scale(" + view.z + ")" }, shown = Math.round(view.z / pxZ * 100);
    useEffect(() => {
      let url = URL.createObjectURL(file);
      return setOrig(url), () => URL.revokeObjectURL(url);
    }, [file]), useEffect(() => {
      let stop = !1;
      setBusy(!0);
      let t = setTimeout(() => {
        encodeImage(file, opt).then((r) => {
          stop || (setRes((old) => (old && old.url && URL.revokeObjectURL(old.url), r ? { url: URL.createObjectURL(r.blob), size: r.blob.size, width: r.width, height: r.height } : null)), setBusy(!1));
        });
      }, 250);
      return () => {
        stop = !0, clearTimeout(t);
      };
    }, [file, opt]);
    let ratio = res ? res.size / file.size : 1, saving = res ? Math.max(0, Math.round((1 - ratio) * 100)) : 0, confirm = () => {
      if (!existing)
        try {
          window.localStorage.setItem(OPT_KEY, JSON.stringify(opt));
        } catch {
        }
      onConfirm(opt);
    };
    return /* @__PURE__ */ wp.element.createElement(Dialog, { title: __(existing ? "Optimize this image" : "Optimize before uploading", "pixelotter"), onClose: onCancel }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-opt" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-opt-preview" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-zoombar", role: "toolbar", "aria-label": __("Zoom", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => zoomTo(view.z / 1.5), "aria-label": __("Zoom out", "pixelotter") }, "\u2212"), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn" + (view.z === 1 ? " on" : ""), onClick: () => zoomTo(1) }, __("Fit", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => zoomTo(pxZ) }, "100 %"), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => zoomTo(pxZ * 2) }, "200 %"), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => zoomTo(pxZ * 4) }, "400 %"), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => zoomTo(view.z * 1.5), "aria-label": __("Zoom in", "pixelotter") }, "+"), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-zoomval" }, shown, " %"), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-zoomhint" }, __("Scroll to zoom, drag to move", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-cmp" + (view.z > 1 ? " zoomed" : ""), ref: frame, style: { "--pos": pos + "%" }, onPointerDown: onDown, onPointerMove: onMove, onPointerUp: onUp, onPointerCancel: onUp, onDoubleClick: () => zoomTo(view.z > 1 ? 1 : pxZ) }, res && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-layer", style: layer }, /* @__PURE__ */ wp.element.createElement("img", { src: res.url, alt: "", draggable: "false" })), orig && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-cmp-before" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-layer", style: layer }, /* @__PURE__ */ wp.element.createElement("img", { src: orig, alt: "", draggable: "false", onLoad: (e) => setNat({ w: e.target.naturalWidth, h: e.target.naturalHeight }) }))), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-cmp-line" }), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-cmp-tag l" }, __("Original", "pixelotter")), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-cmp-tag r" }, __("Optimized", "pixelotter")), busy && /* @__PURE__ */ wp.element.createElement("span", { className: "pp-cmp-busy" }, __("Calculating\u2026", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("input", { type: "range", min: "0", max: "100", value: pos, onChange: (e) => setPos(parseInt(e.target.value, 10)), "aria-label": __("Compare the original and the optimized image", "pixelotter") }), images.length > 1 && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-opt-nav" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", disabled: idx === 0, onClick: () => setIdx(idx - 1), "aria-label": __("Previous image", "pixelotter") }, "\u2039"), /* @__PURE__ */ wp.element.createElement("span", null, sprintf(
      /* translators: 1: image number, 2: number of images */
      __("Image %1$s of %2$s", "pixelotter"),
      fmt(idx + 1),
      fmt(images.length)
    )), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", disabled: idx === images.length - 1, onClick: () => setIdx(idx + 1), "aria-label": __("Next image", "pixelotter") }, "\u203A"))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-opt-side" }, /* @__PURE__ */ wp.element.createElement("fieldset", null, /* @__PURE__ */ wp.element.createElement("legend", null, __("Format", "pixelotter")), showAvif && /* @__PURE__ */ wp.element.createElement("label", null, /* @__PURE__ */ wp.element.createElement("input", { type: "radio", name: "pp-fmt", checked: opt.format === "avif", disabled: !hasAvif, onChange: () => setOpt({ ...opt, format: "avif" }) }), " ", __("AVIF (the smallest files, slower)", "pixelotter")), showAvif && !hasAvif && /* @__PURE__ */ wp.element.createElement("small", { className: "pp-opt-hint" }, __("AVIF is not available: your server cannot process AVIF images (it needs PHP 8.1 or later with GD or Imagick built with AVIF support). Ask your host.", "pixelotter")), !(existing && file.type === "image/webp") && /* @__PURE__ */ wp.element.createElement("label", null, /* @__PURE__ */ wp.element.createElement("input", { type: "radio", name: "pp-fmt", checked: opt.format === "webp", disabled: !canWebp, onChange: () => setOpt({ ...opt, format: "webp" }) }), " ", __("WebP (smaller files)", "pixelotter")), /* @__PURE__ */ wp.element.createElement("label", null, /* @__PURE__ */ wp.element.createElement("input", { type: "radio", name: "pp-fmt", checked: opt.format === "keep", onChange: () => setOpt({ ...opt, format: "keep" }) }), " ", __("Keep the format", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("label", { className: "pp-opt-field" }, /* @__PURE__ */ wp.element.createElement("span", null, __("Quality", "pixelotter"), " ", /* @__PURE__ */ wp.element.createElement("strong", null, png ? "\u2014" : (opt.format === "avif" ? opt.qa : opt.quality) + " %")), /* @__PURE__ */ wp.element.createElement("input", { type: "range", min: opt.format === "avif" ? 20 : 40, max: "100", value: opt.format === "avif" ? opt.qa : opt.quality, disabled: png, onChange: (e) => {
      let v = parseInt(e.target.value, 10);
      setOpt(opt.format === "avif" ? { ...opt, qa: v } : { ...opt, quality: v });
    } }), /* @__PURE__ */ wp.element.createElement("small", null, __(png ? "PNG files are lossless: only the size can change. Choose WebP to compress them." : "Lower means a smaller file and less detail. Check the result on the image.", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("label", { className: "pp-opt-field" }, /* @__PURE__ */ wp.element.createElement("span", null, __("Largest side", "pixelotter")), /* @__PURE__ */ wp.element.createElement("select", { className: "pp-select", value: opt.max, onChange: (e) => setOpt({ ...opt, max: parseInt(e.target.value, 10) }) }, OPT_SIZES.map((v) => /* @__PURE__ */ wp.element.createElement("option", { key: v, value: v }, v ? sprintf(
      /* translators: %s: pixels */
      __("%s px", "pixelotter"),
      fmt(v)
    ) : __("Original size", "pixelotter"))))), /* @__PURE__ */ wp.element.createElement("dl", { className: "pp-opt-stats" }, /* @__PURE__ */ wp.element.createElement("dt", null, __("Original", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, bytesLabel(file.size)), /* @__PURE__ */ wp.element.createElement("dt", null, __("Optimized", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, res ? bytesLabel(res.size) + " \xB7 " + res.width + "\xD7" + res.height : "\u2026", res && saving > 0 && /* @__PURE__ */ wp.element.createElement("strong", { className: "pp-opt-gain" }, " \u2212", saving, " %"))), res && saving === 0 && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-opt-warn" }, __(existing ? "This setting does not make this image smaller: nothing will be changed." : "This setting does not make this image smaller: it will be uploaded as it is.", "pixelotter")), !res && !busy && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-opt-warn" }, __(existing ? "This image cannot be optimized here: nothing will be changed." : "This image cannot be optimized here: it will be uploaded as it is.", "pixelotter")), images.length > 1 && res && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-opt-total" }, sprintf(
      /* translators: 1: number of images, 2: estimated space saved */
      __("Estimated for the %1$s images: about %2$s saved.", "pixelotter"),
      fmt(images.length),
      bytesLabel(Math.max(0, Math.round(imagesBytes * (1 - ratio))))
    )), existing && opt.format !== "keep" && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-opt-ok" }, __("The format changes, so the file address changes too. PixelOtter updates the pages that use it.", "pixelotter")), !(existing && opt.format !== "keep") && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-opt-note" }, __(existing ? "The file address does not change and the original is kept: you can put it back at any time. Camera data (EXIF, location) is removed from the optimized image." : "Camera data (EXIF, location) is removed from optimized images. Files that do not get smaller are uploaded unchanged.", "pixelotter")))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog-actions" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: onCancel }, __("Cancel", "pixelotter")), !existing && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: onSkip }, __("Upload without optimizing", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-primary", disabled: existing && (!res || saving === 0), onClick: confirm }, existing ? opt.format !== "keep" ? __("Continue", "pixelotter") : __("Optimize this image", "pixelotter") : sprintf(
      /* translators: %s: number of files */
      _n("Optimize and upload %s file", "Optimize and upload %s files", files.length, "pixelotter"),
      fmt(files.length)
    ))));
  }
  function MediaCard({ item, selected, onToggle, onOpen, onEnlarge, selectedIds }) {
    let isImage = item.mime.indexOf("image/") === 0 && item.thumb, label = item.mime === "application/pdf" ? "PDF" : (item.mime.split("/")[1] || "").toUpperCase();
    return /* @__PURE__ */ wp.element.createElement(
      "article",
      {
        className: "pp-card" + (selected ? " sel" : ""),
        draggable: !0,
        onDragStart: (e) => {
          let ids = selected ? selectedIds : [item.id];
          e.dataTransfer.setData("text/pixelpup", JSON.stringify(ids)), e.dataTransfer.effectAllowed = "move";
        }
      },
      /* @__PURE__ */ wp.element.createElement("label", { className: "pp-check" }, /* @__PURE__ */ wp.element.createElement("input", { type: "checkbox", checked: selected, onChange: () => onToggle(item.id), "aria-label": sprintf(
        /* translators: %s: media title */
        __("Select %s", "pixelotter"),
        item.title
      ) })),
      /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-thumb", onClick: () => onOpen(item), onDoubleClick: () => onEnlarge(item), "aria-label": sprintf(
        /* translators: %s: media title */
        __("Details of %s", "pixelotter"),
        item.title
      ) }, isImage ? /* @__PURE__ */ wp.element.createElement("img", { src: item.thumb, alt: "", loading: "lazy" }) : /* @__PURE__ */ wp.element.createElement("span", { className: "pp-type" }, label)),
      /* @__PURE__ */ wp.element.createElement("div", { className: "pp-meta" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-title", title: item.title }, item.title), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-sub" }, new Date(item.date).toLocaleDateString(DATA.locale || void 0)))
    );
  }
  function Viewer({ items, index, folders, onClose, onNavigate, onSaved, onMove, onDelete }) {
    let item = items[index], [form, setForm] = useState(null), [saving, setSaving] = useState(!1), [error, setError] = useState(""), [saved, setSaved] = useState(!1);
    useEffect(() => {
      setForm({ title: item.title, alt: item.alt, caption: item.caption, description: item.description }), setError(""), setSaved(!1);
    }, [item.id]);
    let dirty = form && (form.title !== item.title || form.alt !== item.alt || form.caption !== item.caption || form.description !== item.description), isImage = item.mime.indexOf("image/") === 0, folder = folders.find((f) => f.id === item.folder), save = () => (setSaving(!0), api("/media/" + item.id, "POST", form).then((r) => {
      onSaved(item.id, r), setSaved(!0), setError("");
    }).catch((e) => setError(e.message)).then(() => setSaving(!1))), go = (d) => {
      let n = index + d;
      n < 0 || n >= items.length || dirty && !window.confirm(__("You have unsaved changes. Leave without saving?", "pixelotter")) || onNavigate(n);
    }, close = () => {
      dirty && !window.confirm(__("You have unsaved changes. Leave without saving?", "pixelotter")) || onClose();
    };
    if (useEffect(() => {
      let onKey = (e) => {
        let typing = /^(INPUT|TEXTAREA)$/.test((e.target || {}).tagName || "");
        e.key === "Escape" && close(), !typing && e.key === "ArrowLeft" && go(document.dir === "rtl" ? 1 : -1), !typing && e.key === "ArrowRight" && go(document.dir === "rtl" ? -1 : 1), (e.ctrlKey || e.metaKey) && e.key === "s" && (e.preventDefault(), dirty && !saving && save());
      };
      return document.addEventListener("keydown", onKey), () => document.removeEventListener("keydown", onKey);
    }), !form)
      return null;
    let set = (k) => (e) => {
      setForm({ ...form, [k]: e.target.value }), setSaved(!1);
    };
    return /* @__PURE__ */ wp.element.createElement("div", { className: "pp-viewer", role: "dialog", "aria-modal": "true", "aria-label": __("Media details", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("header", { className: "pp-viewer-head" }, /* @__PURE__ */ wp.element.createElement("strong", null, item.filename), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-viewer-pos" }, sprintf(
      /* translators: 1: position, 2: total */
      __("%1$s of %2$s", "pixelotter"),
      fmt(index + 1),
      fmt(items.length)
    )), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-viewer-nav" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => go(-1), disabled: index === 0, "aria-label": __("Previous media", "pixelotter") }, "\u2190"), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => go(1), disabled: index >= items.length - 1, "aria-label": __("Next media", "pixelotter") }, "\u2192"), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: close }, __("Close", "pixelotter")))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-viewer-body" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-viewer-stage" }, isImage ? /* @__PURE__ */ wp.element.createElement("img", { src: item.large || item.url, alt: form.alt }) : /* @__PURE__ */ wp.element.createElement("span", { className: "pp-type pp-type-big" }, (item.mime.split("/")[1] || "").toUpperCase())), /* @__PURE__ */ wp.element.createElement("form", { className: "pp-viewer-side", onSubmit: (e) => {
      e.preventDefault(), dirty && save();
    } }, /* @__PURE__ */ wp.element.createElement("dl", { className: "pp-facts" }, /* @__PURE__ */ wp.element.createElement("dt", null, __("Uploaded on", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, new Date(item.date).toLocaleDateString(DATA.locale || void 0, { dateStyle: "long" })), /* @__PURE__ */ wp.element.createElement("dt", null, __("Uploaded by", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, item.author), /* @__PURE__ */ wp.element.createElement("dt", null, __("Type", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, item.mime), item.bytes > 0 && /* @__PURE__ */ wp.element.createElement(Fragment, null, /* @__PURE__ */ wp.element.createElement("dt", null, __("File size", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, bytesLabel(item.bytes))), item.width > 0 && /* @__PURE__ */ wp.element.createElement(Fragment, null, /* @__PURE__ */ wp.element.createElement("dt", null, __("Dimensions", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, item.width, " \xD7 ", item.height, " px")), /* @__PURE__ */ wp.element.createElement("dt", null, __("Folder", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, folder ? folder.name : __("Unfiled", "pixelotter"))), isImage && /* @__PURE__ */ wp.element.createElement("label", null, __("Alternative text", "pixelotter"), /* @__PURE__ */ wp.element.createElement("textarea", { rows: "2", value: form.alt, onChange: set("alt") }), /* @__PURE__ */ wp.element.createElement("small", null, __("Describe the image for people who cannot see it. Leave empty if it is purely decorative.", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("label", null, __("Title", "pixelotter"), /* @__PURE__ */ wp.element.createElement("input", { type: "text", value: form.title, onChange: set("title") })), /* @__PURE__ */ wp.element.createElement("label", null, __("Caption", "pixelotter"), /* @__PURE__ */ wp.element.createElement("textarea", { rows: "2", value: form.caption, onChange: set("caption") })), /* @__PURE__ */ wp.element.createElement("label", null, __("Description", "pixelotter"), /* @__PURE__ */ wp.element.createElement("textarea", { rows: "3", value: form.description, onChange: set("description") })), /* @__PURE__ */ wp.element.createElement("label", null, __("File address", "pixelotter"), /* @__PURE__ */ wp.element.createElement("input", { type: "text", readOnly: !0, value: item.url, onFocus: (e) => e.target.select() }), /* @__PURE__ */ wp.element.createElement("small", null, __("The file address never changes when you move a media to another folder.", "pixelotter"))), error && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-viewer-error", role: "alert" }, error), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-viewer-actions" }, /* @__PURE__ */ wp.element.createElement("button", { type: "submit", className: "pp-btn primary", disabled: !dirty || saving }, __(saving ? "Saving\u2026" : "Save changes", "pixelotter")), saved && !dirty && /* @__PURE__ */ wp.element.createElement("span", { className: "pp-saved", role: "status" }, __("Saved", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-viewer-more" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => onMove([item.id]) }, __("Move to\u2026", "pixelotter")), item.edit && /* @__PURE__ */ wp.element.createElement("a", { className: "pp-btn", href: item.edit }, __("More options in WordPress", "pixelotter")), /* @__PURE__ */ wp.element.createElement("a", { className: "pp-btn", href: item.url, target: "_blank", rel: "noreferrer" }, __("Open the file", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn danger pp-viewer-delete", onClick: () => onDelete(item) }, __("Delete", "pixelotter"))))));
  }
  function Detail({ item, folders, onClose, onMove, onEnlarge, onOptimize, onRestore }) {
    let folder = folders.find((f) => f.id === item.folder);
    return /* @__PURE__ */ wp.element.createElement("aside", { className: "pp-detail", "aria-label": __("Media details", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-detail-head" }, /* @__PURE__ */ wp.element.createElement("strong", null, __("Media details", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: onClose }, __("Close", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-detail-img" }, item.thumb && item.mime.indexOf("image/") === 0 ? /* @__PURE__ */ wp.element.createElement("img", { src: item.thumb, alt: "" }) : /* @__PURE__ */ wp.element.createElement("span", { className: "pp-type" }, (item.mime.split("/")[1] || "").toUpperCase())), /* @__PURE__ */ wp.element.createElement("dl", null, /* @__PURE__ */ wp.element.createElement("dt", null, __("Title", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, item.title), /* @__PURE__ */ wp.element.createElement("dt", null, __("Type", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, item.mime), /* @__PURE__ */ wp.element.createElement("dt", null, __("Folder", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, folder ? folder.name : __("Unfiled", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dt", null, __("File address", "pixelotter")), /* @__PURE__ */ wp.element.createElement("dd", null, /* @__PURE__ */ wp.element.createElement("input", { type: "text", readOnly: !0, value: item.url, onFocus: (e) => e.target.select() }))), /* @__PURE__ */ wp.element.createElement("p", { className: "pp-note" }, __("The file address never changes when you move a media to another folder.", "pixelotter")), item.optimized && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-opt-done" }, sprintf(
      /* translators: 1: space saved, like "1.2 MB", 2: percentage */
      __("Optimized: %1$s saved (\u2212%2$s %%). The original is kept.", "pixelotter"),
      bytesLabel(item.optimized.saved),
      fmt(item.optimized.original ? Math.round(item.optimized.saved / item.optimized.original * 100) : 0)
    )), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn primary", onClick: onEnlarge }, __("Enlarge and edit", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => onMove([item.id]) }, __("Move to\u2026", "pixelotter")), !1, !1);
  }
  function App() {
    let [data, setData] = useState({ folders: [], all: 0, unfiled: 0 }), [current, setCurrent] = useState({ kind: "all" }), [open, setOpen] = useState(/* @__PURE__ */ new Set()), [items, setItems] = useState([]), [page, setPage] = useState(1), [hasMore, setHasMore] = useState(!1), [loading, setLoading] = useState(!0), [search, setSearch] = useState(""), [mime, setMime] = useState(""), [noalt, setNoalt] = useState(!1), [older, setOlder] = useState(!1), [unusedStatus, setUnusedStatus] = useState(null), [scanning, setScanning] = useState(!1), [noaltCount, setNoaltCount] = useState(null), [children, setChildren] = useState(!1), [view, setView] = useState("grid"), [selected, setSelected] = useState([]), [detail, setDetail] = useState(null), [thumbs, setThumbs] = useState(null), draining = useRef(!1), [viewer, setViewer] = useState(null), [dialog, setDialog] = useState(null), [indexing, setIndexing] = useState(!0), [progress, setProgress] = useState(null), [allMode, setAllMode] = useState(!1), [notice, setNotice] = useState(null), fileInput = useRef(null), reqId = useRef(0), [dupSummary, setDupSummary] = useState(null), loadDupSummary = useCallback(() => Promise.resolve(), []), loadUnused = useCallback(() => Promise.resolve(), []);
    useEffect(() => {
      loadUnused();
    }, [loadUnused]);
    let loadFolders = useCallback(() => api("/folders").then(setData), []);
    useEffect(() => {
      loadFolders().catch((e) => setNotice({ error: !0, text: e.message }));
    }, [loadFolders]);
    let [indexProg, setIndexProg] = useState(null), [indexError, setIndexError] = useState(!1), [dupTick, setDupTick] = useState(0), indexStop = useRef(null), startIndexing = useCallback(() => {
      if (indexStop.current && indexStop.current(), !MANAGE)
        return;
      let stop = !1, limit = 100, fails = 0, rounds = 0;
      indexStop.current = () => {
        stop = !0;
      }, setIndexError(!1), setIndexing(!0);
      let finish2 = () => {
        setIndexing(!1), loadFolders().catch(() => {
        }), loadDupSummary(), setDupTick((t) => t + 1);
      }, run = () => {
        let t0 = Date.now();
        api("/media/index", "POST", { limit }).then((r) => {
          if (stop)
            return;
          fails = 0;
          let took = Date.now() - t0;
          took > 8e3 && limit > 10 ? limit = Math.max(10, Math.floor(limit / 2)) : took < 2e3 && limit < 100 && (limit = Math.min(100, limit * 2)), r.total && setIndexProg({ done: Math.max(0, r.total - (r.remaining || 0)), total: r.total }), r.more && ++rounds < 5e3 ? (rounds % 5 === 0 && (loadFolders().catch(() => {
          }), loadDupSummary(), setDupTick((t) => t + 1)), setTimeout(run, 400)) : finish2();
        }).catch(() => {
          stop || (++fails <= 4 ? (limit = Math.max(10, Math.floor(limit / 2)), setTimeout(run, 1500 * fails)) : (setIndexing(!1), setIndexError(!0)));
        });
      };
      run();
    }, [loadFolders, loadDupSummary]);
    useEffect(() => (startIndexing(), () => {
      indexStop.current && indexStop.current();
    }), []);
    let folderParam = current.kind === "folder" ? String(current.id) : current.kind === "unused" ? "all" : current.kind, query = useMemo(() => {
      let p = new URLSearchParams({ folder: folderParam, per_page: String(PER_PAGE) });
      return children && p.set("children", "1"), search && p.set("search", search), mime && p.set("mime", mime), noalt && p.set("noalt", "1"), current.kind === "unused" && (p.set("unused", "1"), older && p.set("older", "6")), p;
    }, [folderParam, children, search, mime, noalt, older, current.kind]), loadPage = useCallback((n, replace) => {
      if (current.kind === "duplicates" || current.kind === "unused" && !(unusedStatus && unusedStatus.state === "done"))
        return setItems([]), setHasMore(!1), setLoading(!1), Promise.resolve();
      let id = ++reqId.current;
      setLoading(!0);
      let p = new URLSearchParams(query);
      return p.set("page", String(n)), api("/media?" + p.toString()).then((r) => {
        id === reqId.current && (setItems((old) => replace ? r.items : old.concat(r.items)), setPage(n), setHasMore(r.has_more), setLoading(!1));
      }).catch((e) => {
        setLoading(!1), setNotice({ error: !0, text: e.message });
      });
    }, [query, current.kind, unusedStatus && unusedStatus.state === "done"]);
    useEffect(() => {
      setSelected([]), setAllMode(!1), setDetail(null);
      let t = setTimeout(() => loadPage(1, !0), search ? 250 : 0);
      return () => clearTimeout(t);
    }, [loadPage]);
    let folder = current.kind === "folder" ? data.folders.find((f) => f.id === current.id) : null, subfolders = folder ? data.folders.filter((f) => f.parent === folder.id) : [], counts = { all: data.all, unfiled: data.unfiled }, title = current.kind === "duplicates" ? __("Duplicates", "pixelotter") : current.kind === "unused" ? __("Unused media", "pixelotter") : folder ? folder.name : current.kind === "none" ? __("Unfiled", "pixelotter") : __("All media", "pixelotter"), crumbs = [];
    for (let f = folder, g = 0; f && g < 20; f = data.folders.find((x) => x.id === f.parent), g++)
      crumbs.unshift(f);
    let total = folder ? folder.total : current.kind === "none" ? data.unfiled : current.kind === "unused" ? unusedStatus ? unusedStatus.unused : 0 : data.all, canSelectAll = (current.kind === "folder" || current.kind === "none") && !search && !mime && !children && !noalt, allTotal = current.kind === "folder" && folder ? folder.direct : current.kind === "none" ? data.unfiled : 0, countNoalt = useCallback(() => {
      if (current.kind === "duplicates" || current.kind === "unused")
        return Promise.resolve();
      let p = new URLSearchParams({ folder: folderParam });
      return children && p.set("children", "1"), search && p.set("search", search), api("/media/noalt?" + p.toString()).then((r) => setNoaltCount(r.count)).catch(() => setNoaltCount(null));
    }, [folderParam, children, search, current.kind]);
    useEffect(() => {
      let t = setTimeout(countNoalt, search ? 400 : 0);
      return () => clearTimeout(t);
    }, [countNoalt, indexing]);
    let applyAlt = null, runScan = null, selectEveryUnused = null, setAside = null, select = (c) => {
      setCurrent(c), c.kind === "folder" && setOpen((s) => new Set(s).add(c.id));
    }, toast = (text, error, failed, undo) => {
      setNotice({ text, error, failed, undo }), error || setTimeout(() => setNotice((n) => n && n.text === text ? null : n), undo ? 3e4 : 9e3);
    }, finish = (text, error, failed, undo) => Promise.all([loadFolders(), loadPage(1, !0), loadUnused()]).then(() => {
      setProgress(null), toast(text, error, failed, undo);
    }), newToken = () => Math.random().toString(36).slice(2, 12) + Date.now().toString(36), undoMove = (token) => (setNotice(null), setProgress({ label: __("Undoing the move", "pixelotter"), detail: "", value: 50 }), api("/media/undo", "POST", { token }).then((r) => finish(r.restored ? sprintf(
      /* translators: %s: number of media */
      _n("%s media put back.", "%s media put back.", r.restored, "pixelotter"),
      fmt(r.restored)
    ) : __("Nothing to undo.", "pixelotter"))).catch((e) => finish(e.message, !0))), moveIds = (ids, target) => {
      setViewer(null);
      let total2 = ids.length, done = 0, token = newToken();
      setProgress({ label: __("Moving media", "pixelotter"), detail: sprintf(
        /* translators: 1: media done, 2: media total */
        __("%1$s of %2$s", "pixelotter"),
        fmt(0),
        fmt(total2)
      ), value: 0 });
      let chunks = [];
      for (let i = 0; i < total2; i += 500)
        chunks.push(ids.slice(i, i + 500));
      return chunks.reduce((p, c) => p.then(() => api("/media/move", "POST", { ids: c, folder: target, undo: token }).then((r) => {
        done += r.moved, setProgress({ label: __("Moving media", "pixelotter"), detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(done), fmt(total2)), value: done / total2 * 100 });
      })), Promise.resolve()).then(() => {
        setSelected([]), setAllMode(!1), setDetail(null);
      }).then(() => finish(sprintf(
        /* translators: %s: number of media */
        _n("%s media moved.", "%s media moved.", done, "pixelotter"),
        fmt(done)
      ), !1, null, done ? token : null)).catch((e) => finish(e.message, !0));
    };
    useEffect(() => {
      api("/organize").then((r) => {
        r.show && setDialog({ type: "welcome", first: !0, counts: r });
      }).catch(() => {
      });
    }, []);
    let openArrange = () => api("/organize").then((r) => {
      r.total > 0 ? setDialog({ type: "welcome", first: !1, counts: r }) : toast(__("Every media is already in a folder.", "pixelotter"));
    }).catch((e) => toast(e.message, !0)), answered = () => api("/organize", "POST", {}).catch(() => {
    }), arrange = (chosen, total2) => {
      setDialog(null), answered();
      let token = newToken(), done = 0, label = __("Arranging media", "pixelotter"), show = () => setProgress({ label, detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(Math.min(done, total2)), fmt(total2)), value: Math.min(99, done / Math.max(1, total2) * 100) });
      show();
      let fill = (folder2, mime2) => api("/media/move", "POST", { selection: { folder: "none", mime: mime2 }, folder: folder2, limit: 1e3, undo: token }).then((r) => (done += r.moved, show(), r.done ? null : fill(folder2, mime2)));
      return chosen.reduce((p, t) => p.then(() => api("/folders").then((d) => {
        let have = d.folders.find((f) => f.parent === 0 && f.name === t.name);
        return have ? have.id : api("/folders", "POST", { name: t.name }).then((r) => r.id);
      }).then((id) => t.mimes.reduce((q, m) => q.then(() => fill(id, m)), Promise.resolve()))), Promise.resolve()).then(() => finish(sprintf(
        /* translators: %s: number of media */
        _n("%s media arranged.", "%s media arranged.", done, "pixelotter"),
        fmt(done)
      ), !1, null, done ? token : null)).catch((e) => finish(e.message, !0));
    }, [optItem, setOptItem] = useState(null), startOptimize = null, [convAsk, setConvAsk] = useState(null), applyOptimize = null, confirmOptimize = null, restoreOriginal = null, moveAll = (target) => {
      let total2 = allTotal, sel = { folder: current.kind === "folder" ? current.id : "none" }, done = 0, token = newToken();
      if (target === 0 && sel.folder === "none")
        return finish(__("These media are already unfiled.", "pixelotter"));
      let step = () => api("/media/move", "POST", { selection: sel, folder: target, limit: 1e3, undo: token }).then((r) => (done += r.moved, setProgress({ label: __("Moving media", "pixelotter"), detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(Math.min(done, total2)), fmt(total2)), value: Math.min(99, done / Math.max(1, total2) * 100) }), r.done ? null : step()));
      return setProgress({ label: __("Moving media", "pixelotter"), detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(0), fmt(total2)), value: 0 }), step().then(() => {
        setSelected([]), setAllMode(!1), setDetail(null);
      }).then(() => finish(sprintf(_n("%s media moved.", "%s media moved.", done, "pixelotter"), fmt(done)), !1, null, done ? token : null)).catch((e) => finish(e.message, !0));
    }, deleteMedia = (ids, all) => {
      setViewer(null);
      let total2 = all ? allTotal : ids.length, sel = { folder: current.kind === "folder" ? current.id : "none" }, done = 0, denied = 0, label = __("Deleting media", "pixelotter"), show = () => setProgress({ label, detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(Math.min(done, total2)), fmt(total2)), value: Math.min(99, done / Math.max(1, total2) * 100) }), step = (body) => api("/media/delete", "POST", body).then((r) => (done += r.deleted, denied += r.denied, show(), r));
      show();
      let run;
      if (all) {
        let loop = () => step({ selection: sel, limit: 50 }).then((r) => r.done ? null : loop());
        run = loop();
      } else {
        let chunks = [];
        for (let i = 0; i < ids.length; i += 50)
          chunks.push(ids.slice(i, i + 50));
        run = chunks.reduce((p, c) => p.then(() => step({ ids: c })), Promise.resolve());
      }
      return run.then(() => {
        setSelected([]), setAllMode(!1), setDetail(null);
      }).then(() => finish(sprintf(
        /* translators: %s: number of media */
        _n("%s media deleted.", "%s media deleted.", done, "pixelotter"),
        fmt(done)
      ) + (denied ? " " + sprintf(
        /* translators: %s: number of media */
        __("%s could not be deleted (not allowed).", "pixelotter"),
        fmt(denied)
      ) : ""), denied > 0)).catch((e) => finish(e.message, !0));
    }, optRef = useRef(null), [optAsk, setOptAsk] = useState(null), startUpload = (list) => {
      let files = Array.from(list);
      files.some((f) => OPT_TYPES.indexOf(f.type) !== -1) ? setOptAsk(files) : upload(files, null);
    }, upload = async (fileList, opt) => {
      optRef.current = opt || null;
      let saved = 0, files = Array.from(fileList), target = current.kind === "folder" ? current.id : 0, skipped = [], failed = [], todo = files, todoHashes = [];
      try {
        setProgress({ label: __("Checking files", "pixelotter"), detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(0), fmt(files.length)), value: 0 });
        let hashes = [];
        for (let i = 0; i < files.length; i++)
          hashes.push(await fingerprint(files[i])), setProgress({ label: __("Checking files", "pixelotter"), detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(i + 1), fmt(files.length)), value: (i + 1) / files.length * 100 });
        let known = {}, toCheck = hashes.filter(Boolean);
        for (let i = 0; i < toCheck.length; i += 200) {
          let r = await api("/media/check", "POST", { hashes: toCheck.slice(i, i + 200) });
          Object.assign(known, r.found);
        }
        let seen = /* @__PURE__ */ new Set();
        todoHashes = [], todo = files.filter((f, i) => {
          let h = hashes[i];
          return h && (known[h] || seen.has(h)) ? (skipped.push({ name: f.name, where: known[h] ? known[h].folder : "" }), !1) : (h && seen.add(h), todoHashes.push(h), !0);
        });
        let out = todo.slice(), sizes = todo.map((f) => f.size), prepared = new Array(todo.length).fill(!1), loaded = new Array(todo.length).fill(0), finished = 0, show = () => setProgress({ label: __("Uploading media", "pixelotter"), detail: sprintf(__("%1$s of %2$s", "pixelotter"), fmt(finished), fmt(todo.length)), value: loaded.reduce((a, b) => a + b, 0) / (sizes.reduce((a, b) => a + b, 0) || 1) * 100 });
        show();
        let next = 0, limit = 3, calm = 0, send = async (i) => {
          let last;
          if (opt && !prepared[i]) {
            prepared[i] = !0;
            try {
              let o = await optimizeFile(todo[i], opt);
              o !== todo[i] && (saved += todo[i].size - o.size, out[i] = o, sizes[i] = o.size);
            } catch {
            }
          }
          for (let attempt = 1; attempt <= 3; attempt++)
            try {
              return await xhrUpload(out[i], target, (b) => {
                loaded[i] = b, show();
              }, out[i] !== todo[i] ? todoHashes[i] : "", !opt || !opt.max || opt.max > 2560);
            } catch (e) {
              if (last = e, loaded[i] = 0, calm = 0, !e.retry)
                throw e;
              if (limit = Math.max(1, limit - 1), await sleep(2500 * attempt), todoHashes[i])
                try {
                  let r = await api("/media/check", "POST", { hashes: [todoHashes[i]] });
                  if (r.found && r.found[todoHashes[i]])
                    return loaded[i] = sizes[i], null;
                } catch {
                }
            }
          throw last;
        }, worker = async (rank) => {
          for (; next < todo.length; ) {
            if (rank >= limit) {
              await sleep(1e3);
              continue;
            }
            let i = next++;
            try {
              await send(i), ++calm >= 15 && limit < 3 && (limit++, calm = 0);
            } catch (e) {
              failed.push({ file: todo[i], name: todo[i].name, message: e.message }), loaded[i] = sizes[i];
            }
            finished++, show();
          }
        };
        await Promise.all([worker(0), worker(1), worker(2)]);
      } catch (e) {
        failed.push({ file: null, name: "", message: e.message });
      }
      let sent = todo.length - failed.filter((f) => f.file).length, parts = [];
      return (sent > 0 || !skipped.length) && parts.push(sprintf(
        /* translators: %s: number of files */
        _n("%s file uploaded.", "%s files uploaded.", Math.max(0, sent), "pixelotter"),
        fmt(Math.max(0, sent))
      )), skipped.length && parts.push(sprintf(
        /* translators: 1: number of files, 2: file names */
        _n("%1$s file skipped, already in the library: %2$s.", "%1$s files skipped, already in the library: %2$s.", skipped.length, "pixelotter"),
        fmt(skipped.length),
        skipped.slice(0, 3).map((x) => x.name + (x.where ? " (" + x.where + ")" : "")).join(", ") + (skipped.length > 3 ? "\u2026" : "")
      )), saved > 0 && parts.push(sprintf(
        /* translators: %s: space saved, like "12.4 MB" */
        __("Optimization saved %s.", "pixelotter"),
        bytesLabel(saved)
      )), failed.length && parts.push(sprintf(
        /* translators: %s: number of files */
        _n("%s file failed.", "%s files failed.", failed.length, "pixelotter"),
        fmt(failed.length)
      )), finish(parts.join(" "), failed.length > 0, failed.length ? failed : void 0);
    }, toggle = (id) => setSelected((s) => s.includes(id) ? s.filter((x) => x !== id) : s.concat(id)), saveFolder = (kind, values) => api(kind === "new" ? "/folders" : "/folders/" + folder.id, "POST", values).then((r) => loadFolders().then(() => {
      kind === "new" && select({ kind: "folder", id: r.id });
    })).then(() => setDialog(null)).catch((e) => toast(e.message, !0)), reorderFolder = (dragged, target, pos) => {
      let d = data.folders.find((f) => f.id === dragged), t = data.folders.find((f) => f.id === target);
      if (!d || target && !t)
        return;
      let newParent = target ? pos === "inside" ? target : t.parent : 0, moved = newParent !== d.parent, ids = data.folders.filter((f) => f.parent === newParent && f.id !== dragged).map((f) => f.id);
      return target && pos !== "inside" ? ids.splice(ids.indexOf(target) + (pos === "after" ? 1 : 0), 0, dragged) : ids.push(dragged), (moved ? api("/folders/" + dragged, "POST", { parent: newParent }) : Promise.resolve()).then(() => ids.length > 1 ? api("/folders/order", "POST", { ids }) : null).then(() => (newParent && setOpen((o) => new Set(o).add(newParent)), loadFolders())).catch((e) => toast(e.message, !0));
    }, deleteFolder = () => api("/folders/" + folder.id, "DELETE").then(() => (setDialog(null), select({ kind: folder.parent ? "folder" : "all", id: folder.parent }), loadFolders())).catch((e) => toast(e.message, !0)), drain = async (start) => {
      if (draining.current)
        return;
      draining.current = !0;
      let total2 = start, failures = 0;
      setThumbs({ total: total2, left: start });
      try {
        for (; failures < 3; ) {
          let r;
          try {
            r = await api("/media/thumbnails", "POST", { limit: 3 });
          } catch {
            failures++, await sleep(2e3);
            continue;
          }
          if (failures = 0, r.done.length && setItems((list) => list.map((x) => {
            let d = r.done.find((y) => y.id === x.id);
            return d ? { ...x, ...d } : x;
          })), setThumbs({ total: Math.max(total2, r.remaining), left: r.remaining }), r.remaining < 1 || !r.done.length)
            break;
        }
      } finally {
        draining.current = !1, setThumbs(null), loadFolders().catch(() => {
        });
      }
    };
    useEffect(() => {
      data.thumbs_pending > 0 && !draining.current && drain(data.thumbs_pending);
    }, [data.thumbs_pending]);
    let single = selected.length === 1 ? items.find((i) => i.id === selected[0]) : null, detailItem = detail ? items.find((i) => i.id === detail.id) || detail : single, unusedWait = current.kind === "unused" && !(unusedStatus && unusedStatus.state === "done"), unusedSeen = () => {
      try {
        return window.localStorage.getItem("pixelpup_unused_seen") === "1";
      } catch {
        return !0;
      }
    }, viewerIndex = viewer ? items.findIndex((i) => i.id === viewer) : -1;
    return /* @__PURE__ */ wp.element.createElement("div", { className: "pp-app" }, /* @__PURE__ */ wp.element.createElement("header", { className: "pp-head" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-brand" }, /* @__PURE__ */ wp.element.createElement("svg", { width: "32", height: "32", viewBox: "0 0 32 32", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement("rect", { x: "2", y: "6", width: "28", height: "22", rx: "4", fill: "#F28C38" }), /* @__PURE__ */ wp.element.createElement("path", { d: "M5 5 L12 5 L9 13 Z", fill: "#F28C38" }), /* @__PURE__ */ wp.element.createElement("path", { d: "M27 5 L20 5 L23 13 Z", fill: "#F28C38" }), /* @__PURE__ */ wp.element.createElement("rect", { x: "9", y: "14", width: "4", height: "4", fill: "#1B2236" }), /* @__PURE__ */ wp.element.createElement("rect", { x: "19", y: "14", width: "4", height: "4", fill: "#1B2236" }), /* @__PURE__ */ wp.element.createElement("rect", { x: "14", y: "20", width: "4", height: "3", fill: "#1B2236" })), /* @__PURE__ */ wp.element.createElement("span", null, "PixelOtter"), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-edition " + (DATA.edition === "free" ? "is-free" : "is-pro") }, DATA.edition === "free" ? __("Free", "pixelotter") : __("Pro", "pixelotter")), DATA.license && DATA.license.trial && /* @__PURE__ */ wp.element.createElement("a", { className: "pp-trial" + (DATA.license.locked || DATA.license.days_left <= 7 ? " is-soon" : ""), href: DATA.license.url }, DATA.license.locked ? __("Trial ended", "pixelotter") : DATA.license.days_left === 0 ? __("Trial: last day", "pixelotter") : sprintf(
      /* translators: %d: days left */
      _n("Trial: %d day left", "Trial: %d days left", DATA.license.days_left, "pixelotter"),
      DATA.license.days_left
    ))), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-version" }, sprintf(
      /* translators: %s: plugin version */
      __("Version %s", "pixelotter"),
      DATA.version
    ))), /* @__PURE__ */ wp.element.createElement("section", { className: "pp-toolbar" }, /* @__PURE__ */ wp.element.createElement("label", { className: "pp-search" }, /* @__PURE__ */ wp.element.createElement("svg", { width: "18", height: "18", viewBox: "0 0 24 24", fill: "none", stroke: "#5B6475", strokeWidth: "2", strokeLinecap: "round", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement("circle", { cx: "11", cy: "11", r: "7" }), /* @__PURE__ */ wp.element.createElement("path", { d: "M20 20 L16 16" })), /* @__PURE__ */ wp.element.createElement("input", { type: "search", value: search, onChange: (e) => setSearch(e.target.value), placeholder: __("Search media", "pixelotter"), "aria-label": __("Search media", "pixelotter") })), /* @__PURE__ */ wp.element.createElement("select", { className: "pp-select", value: mime, onChange: (e) => setMime(e.target.value), "aria-label": __("Type", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("option", { value: "" }, __("Type: all", "pixelotter")), /* @__PURE__ */ wp.element.createElement("option", { value: "image" }, __("Images", "pixelotter")), /* @__PURE__ */ wp.element.createElement("option", { value: "video" }, __("Videos", "pixelotter")), /* @__PURE__ */ wp.element.createElement("option", { value: "audio" }, __("Audio", "pixelotter")), /* @__PURE__ */ wp.element.createElement("option", { value: "application" }, __("Documents", "pixelotter"))), current.kind === "none" && data.unfiled > 0 && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-chip", onClick: openArrange }, __("Arrange by type\u2026", "pixelotter")), !1, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-chip" + (noalt ? " on" : ""), "aria-pressed": noalt, onClick: () => setNoalt(!noalt), title: __("Show only the images that have no alternative text", "pixelotter") }, __("No alternative text", "pixelotter"), noaltCount !== null && current.kind !== "unused" && /* @__PURE__ */ wp.element.createElement("span", { className: "pp-chip-n" }, fmt(noaltCount))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-spacer" }), /* @__PURE__ */ wp.element.createElement("div", { role: "group", "aria-label": __("Display mode", "pixelotter"), className: "pp-toggle-group" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", "aria-pressed": view === "grid", onClick: () => setView("grid"), "aria-label": __("Grid view", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("svg", { width: "20", height: "20", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2", strokeLinejoin: "round", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement("rect", { x: "4", y: "4", width: "6", height: "6", rx: "1" }), /* @__PURE__ */ wp.element.createElement("rect", { x: "14", y: "4", width: "6", height: "6", rx: "1" }), /* @__PURE__ */ wp.element.createElement("rect", { x: "4", y: "14", width: "6", height: "6", rx: "1" }), /* @__PURE__ */ wp.element.createElement("rect", { x: "14", y: "14", width: "6", height: "6", rx: "1" }))), /* @__PURE__ */ wp.element.createElement("button", { type: "button", "aria-pressed": view === "list", onClick: () => setView("list"), "aria-label": __("List view", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("svg", { width: "20", height: "20", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2", strokeLinecap: "round", "aria-hidden": "true" }, /* @__PURE__ */ wp.element.createElement("path", { d: "M4 7 H20 M4 12 H20 M4 17 H20" })))), /* @__PURE__ */ wp.element.createElement("input", { ref: fileInput, type: "file", multiple: !0, hidden: !0, onChange: (e) => {
      startUpload(e.target.files), e.target.value = "";
    } }), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-primary", onClick: () => fileInput.current.click() }, __("Add media", "pixelotter"))), progress && /* @__PURE__ */ wp.element.createElement(ProgressBar, { label: progress.label, detail: progress.detail, value: progress.value }), !progress && notice && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-notice" + (notice.error ? " err" : ""), role: "status" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-notice-body" }, /* @__PURE__ */ wp.element.createElement("div", null, notice.text), notice.failed && /* @__PURE__ */ wp.element.createElement("details", null, /* @__PURE__ */ wp.element.createElement("summary", null, __("Show the files that failed", "pixelotter")), /* @__PURE__ */ wp.element.createElement("ul", null, notice.failed.map((f, i) => /* @__PURE__ */ wp.element.createElement("li", { key: i }, /* @__PURE__ */ wp.element.createElement("strong", null, f.name || __("Error", "pixelotter")), " \u2014 ", f.message)))), notice.undo && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => undoMove(notice.undo) }, __("Undo", "pixelotter")), notice.failed && notice.failed.some((f) => f.file) && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => {
      let again = notice.failed.filter((f) => f.file).map((f) => f.file);
      setNotice(null), upload(again, optRef.current);
    } }, __("Retry the files that failed", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-close", onClick: () => setNotice(null), "aria-label": __("Dismiss", "pixelotter") }, "\xD7")), !progress && thumbs && /* @__PURE__ */ wp.element.createElement(ProgressBar, { label: __("Creating thumbnails", "pixelotter"), detail: sprintf(
      /* translators: %s: number of images */
      _n("%s image left", "%s images left", thumbs.left, "pixelotter"),
      fmt(thumbs.left)
    ), value: (thumbs.total - thumbs.left) / Math.max(1, thumbs.total) * 100 }), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-body" }, /* @__PURE__ */ wp.element.createElement("aside", { className: "pp-side" }, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-side-head" }, /* @__PURE__ */ wp.element.createElement("h2", null, __("Folders", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => setDialog({ type: "new" }) }, __("New", "pixelotter"))), /* @__PURE__ */ wp.element.createElement(Tree, { folders: data.folders, current, open, setOpen, onSelect: select, onDropMedia: moveIds, onReorder: reorderFolder, counts, dupExtra: dupSummary && dupSummary.extra > 0 ? dupSummary.extra : null, unusedCount: unusedStatus && unusedStatus.state === "done" && unusedStatus.unused > 0 ? unusedStatus.unused : null }), /* @__PURE__ */ wp.element.createElement("p", { className: "pp-note" }, __("Drag media onto a folder to file them. File addresses never change.", "pixelotter"))), /* @__PURE__ */ wp.element.createElement("section", { className: "pp-main" }, /* @__PURE__ */ wp.element.createElement(Fragment, null, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-title-row" }, /* @__PURE__ */ wp.element.createElement("div", null, crumbs.length > 1 && /* @__PURE__ */ wp.element.createElement("nav", { className: "pp-crumbs", "aria-label": __("Path", "pixelotter") }, crumbs.slice(0, -1).map((c) => /* @__PURE__ */ wp.element.createElement("button", { key: c.id, type: "button", onClick: () => select({ kind: "folder", id: c.id }) }, c.name, " /"))), /* @__PURE__ */ wp.element.createElement("h1", null, title, " ", /* @__PURE__ */ wp.element.createElement("span", { className: "pp-total" }, sprintf(
      /* translators: %s: number of media */
      _n("%s media", "%s media", total, "pixelotter"),
      fmt(total)
    ))), folder && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-sub", title: __("Size of the media files, sub-folders included. Thumbnails are not counted.", "pixelotter") }, sprintf(
      /* translators: %s: total size of the folder, like "675.7 MB" */
      __("Total size: %s", "pixelotter"),
      indexing && !folder.bytes_total ? __("calculating\u2026", "pixelotter") : bytesLabel(folder.bytes_total)
    )), folder && folder.direct !== folder.total && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-sub" }, sprintf(
      /* translators: %s: number of media directly in the folder */
      __("including %s directly in this folder", "pixelotter"),
      fmt(folder.direct)
    ))), folder && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-actions" }, !1, MANAGE && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => setDialog({ type: "rename" }) }, __("Rename", "pixelotter")), MANAGE && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn danger", onClick: () => setDialog({ type: "delete" }) }, __("Delete folder", "pixelotter")))), subfolders.length > 0 && current.kind !== "none" && /* @__PURE__ */ wp.element.createElement(Fragment, null, /* @__PURE__ */ wp.element.createElement("h2", { className: "pp-h2" }, sprintf(
      /* translators: %s: number of sub-folders */
      _n("Sub-folder (%s)", "Sub-folders (%s)", subfolders.length, "pixelotter"),
      fmt(subfolders.length)
    )), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-subs" }, subfolders.map((f) => /* @__PURE__ */ wp.element.createElement("button", { key: f.id, type: "button", className: "pp-sub-card", onClick: () => select({ kind: "folder", id: f.id }) }, /* @__PURE__ */ wp.element.createElement("span", { className: "pp-sub-ico", style: { background: (f.color || "#3B6FD4") + "22" } }, /* @__PURE__ */ wp.element.createElement(FolderIcon, { color: f.color })), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-sub-name" }, f.name), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-count" }, sprintf(
      /* translators: %s: number of media */
      _n("%s media", "%s media", f.total, "pixelotter"),
      fmt(f.total)
    )))))), !1, !unusedWait && /* @__PURE__ */ wp.element.createElement(Fragment, null, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-list-head" }, /* @__PURE__ */ wp.element.createElement("h2", { className: "pp-h2" }, __(folder ? "Media in this folder" : "Media", "pixelotter")), !1, canSelectAll && allTotal > 0 && selected.length === 0 && !allMode && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => {
      setAllMode(!0), setSelected(items.map((i) => i.id));
    } }, __("Select all", "pixelotter")), folder && subfolders.length > 0 && /* @__PURE__ */ wp.element.createElement("label", { className: "pp-inline" }, /* @__PURE__ */ wp.element.createElement("input", { type: "checkbox", checked: children, onChange: (e) => setChildren(e.target.checked) }), " ", __("Include media from sub-folders", "pixelotter"))), noalt && noaltCount > 0 && selected.length === 0 && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-bulk", role: "region", "aria-label": __("Alternative text", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("strong", null, sprintf(
      /* translators: %s: number of images */
      _n("%s image has no alternative text here", "%s images have no alternative text here", noaltCount, "pixelotter"),
      fmt(noaltCount)
    )), !1), (selected.length > 0 || allMode) && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-bulk", role: "region", "aria-label": __("Selection", "pixelotter") }, /* @__PURE__ */ wp.element.createElement("strong", null, allMode ? sprintf(
      /* translators: %s: number of media */
      __("All %s media of the folder are selected", "pixelotter"),
      fmt(allTotal)
    ) : sprintf(
      /* translators: %s: number of selected media */
      _n("%s selected", "%s selected", selected.length, "pixelotter"),
      fmt(selected.length)
    )), canSelectAll && !allMode && allTotal > selected.length && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => {
      setAllMode(!0), setSelected(items.map((i) => i.id));
    } }, sprintf(
      /* translators: %s: number of media in the folder */
      __("Select all %s media of the folder", "pixelotter"),
      fmt(allTotal)
    )), !1, !1, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => setDialog({ type: "move", ids: selected, all: allMode }) }, __("Move to\u2026", "pixelotter")), !1, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => {
      setSelected([]), setAllMode(!1);
    } }, __("Clear selection", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn danger pp-bulk-delete", onClick: () => setDialog({ type: "deleteMedia", ids: selected, all: allMode }) }, __("Delete", "pixelotter"))), !loading && items.length === 0 && /* @__PURE__ */ wp.element.createElement("p", { className: "pp-empty" }, __("No media here yet. Add media or drag some from another folder.", "pixelotter")), /* @__PURE__ */ wp.element.createElement("div", { className: view === "grid" ? "pp-grid" : "pp-listview" }, items.map((it) => /* @__PURE__ */ wp.element.createElement(MediaCard, { key: it.id, item: it, selected: selected.includes(it.id), selectedIds: selected, onToggle: toggle, onOpen: setDetail, onEnlarge: (it2) => setViewer(it2.id) }))), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-more" }, loading && /* @__PURE__ */ wp.element.createElement("span", null, __("Loading\u2026", "pixelotter")), !loading && hasMore && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn big", onClick: () => loadPage(page + 1, !1) }, sprintf(
      /* translators: %s: number of media to load */
      __("Show the next %s", "pixelotter"),
      fmt(PER_PAGE)
    )))))), detailItem && /* @__PURE__ */ wp.element.createElement(Detail, { item: detailItem, folders: data.folders, onClose: () => {
      setDetail(null), setSelected([]);
    }, onMove: (ids) => setDialog({ type: "move", ids }), onEnlarge: () => setViewer(detailItem.id), onOptimize: startOptimize, onRestore: restoreOriginal })), viewerIndex >= 0 && /* @__PURE__ */ wp.element.createElement(
      Viewer,
      {
        items,
        index: viewerIndex,
        folders: data.folders,
        onClose: () => setViewer(null),
        onNavigate: (n) => {
          setViewer(items[n].id), hasMore && n >= items.length - 3 && !loading && loadPage(page + 1, !1);
        },
        onSaved: (id, r) => {
          setItems((list) => list.map((x) => x.id === id ? { ...x, ...r } : x)), countNoalt();
        },
        onMove: (ids) => setDialog({ type: "move", ids }),
        onDelete: (it) => setDialog({ type: "deleteMedia", ids: [it.id], all: !1 })
      }
    ), !1, !1, optAsk && /* @__PURE__ */ wp.element.createElement(OptimizeDialog, { files: optAsk, onCancel: () => setOptAsk(null), onSkip: () => {
      let f = optAsk;
      setOptAsk(null), upload(f, null);
    }, onConfirm: (o) => {
      let f = optAsk;
      setOptAsk(null), upload(f, o);
    } }), !1, dialog && dialog.type === "move" && /* @__PURE__ */ wp.element.createElement(MoveDialog, { folders: data.folders, count: dialog.all ? allTotal : dialog.ids.length, exclude: current.kind === "folder" ? current.id : 0, onClose: () => setDialog(null), onMove: (target, newName) => {
      let d = dialog;
      setDialog(null);
      let go = (t) => d.all ? moveAll(t) : moveIds(d.ids, t);
      newName ? api("/folders", "POST", { name: newName, parent: target, color: "#3B6FD4" }).then((r) => loadFolders().then(() => go(r.id))).catch((e) => toast(e.message, !0)) : go(target);
    } }), !1, dialog && (dialog.type === "new" || dialog.type === "rename") && /* @__PURE__ */ wp.element.createElement(NameDialog, { kind: dialog.type, folders: data.folders, folder, parentDefault: folder ? folder.id : 0, onClose: () => setDialog(null), onSave: saveFolder }), dialog && dialog.type === "welcome" && /* @__PURE__ */ wp.element.createElement(WelcomeDialog, { first: dialog.first, counts: dialog.counts, onClose: () => {
      dialog.first && answered(), setDialog(null);
    }, onArrange: arrange }), !1, !1, dialog && dialog.type === "deleteMedia" && /* @__PURE__ */ wp.element.createElement(Dialog, { title: __("Delete these media permanently?", "pixelotter"), onClose: () => setDialog(null) }, /* @__PURE__ */ wp.element.createElement("p", null, sprintf(
      /* translators: %s: number of media */
      _n("%s media will be deleted for good, with its file and all its sizes. This cannot be undone, and anywhere it is used on your site it will no longer display.", "%s media will be deleted for good, with their files and all their sizes. This cannot be undone, and anywhere they are used on your site they will no longer display.", dialog.all ? allTotal : dialog.ids.length, "pixelotter"),
      fmt(dialog.all ? allTotal : dialog.ids.length)
    )), !1, /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog-actions" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => setDialog(null) }, __("Cancel", "pixelotter")), !1, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn danger", onClick: () => {
      let d = dialog;
      setDialog(null), deleteMedia(d.ids, d.all);
    } }, __("Delete permanently", "pixelotter")))), dialog && dialog.type === "delete" && folder && /* @__PURE__ */ wp.element.createElement(Dialog, { title: __("Delete this folder?", "pixelotter"), onClose: () => setDialog(null) }, /* @__PURE__ */ wp.element.createElement("p", null, sprintf(
      /* translators: %s: folder name */
      __("The folder \u201C%s\u201D will be deleted. Its media are not deleted: they go back to \u201CUnfiled\u201D, and its sub-folders move up one level.", "pixelotter"),
      folder.name
    )), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog-actions" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => setDialog(null) }, __("Cancel", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn danger", onClick: deleteFolder }, __("Delete folder", "pixelotter")))));
  }
  var arrangeTypes = () => [
    { key: "image", name: __("Images", "pixelotter"), mimes: ["image/%"] },
    { key: "document", name: __("Documents", "pixelotter"), mimes: ["application/%", "text/%"] },
    { key: "video", name: __("Videos", "pixelotter"), mimes: ["video/%"] },
    { key: "audio", name: __("Audio", "pixelotter"), mimes: ["audio/%"] }
  ];
  function WelcomeDialog({ first, counts, onClose, onArrange }) {
    let types = arrangeTypes().filter((t) => counts[t.key] > 0), [on, setOn] = useState(() => new Set(types.map((t) => t.key))), flip = (k) => setOn((s) => {
      let n = new Set(s);
      return n.has(k) ? n.delete(k) : n.add(k), n;
    }), chosen = types.filter((t) => on.has(t.key)), total = chosen.reduce((n, t) => n + counts[t.key], 0);
    return /* @__PURE__ */ wp.element.createElement(Dialog, { title: __(first ? "Welcome to PixelOtter" : "Arrange media by type", "pixelotter"), onClose }, /* @__PURE__ */ wp.element.createElement("p", null, sprintf(
      /* translators: %s: number of media */
      _n("Your site already has %s media that is not in a folder. Would you like PixelOtter to arrange it by type? You can then reorganize everything as you wish.", "Your site already has %s media that are not in a folder. Would you like PixelOtter to arrange them by type? You can then reorganize everything as you wish.", counts.total, "pixelotter"),
      fmt(counts.total)
    )), /* @__PURE__ */ wp.element.createElement("ul", { className: "pp-wl" }, types.map((t) => /* @__PURE__ */ wp.element.createElement("li", { key: t.key }, /* @__PURE__ */ wp.element.createElement("label", null, /* @__PURE__ */ wp.element.createElement("input", { type: "checkbox", checked: on.has(t.key), onChange: () => flip(t.key) }), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-wl-name" }, t.name, " ", /* @__PURE__ */ wp.element.createElement("span", { className: "pp-wl-n" }, sprintf(
      /* translators: %s: number of files */
      _n("%s file", "%s files", counts[t.key], "pixelotter"),
      fmt(counts[t.key])
    ))), /* @__PURE__ */ wp.element.createElement("span", { className: "pp-wl-to" }, sprintf(
      /* translators: %s: folder name */
      __("into the folder \u201C%s\u201D", "pixelotter"),
      t.name
    )))))), /* @__PURE__ */ wp.element.createElement("p", { className: "pp-note" }, __("Nothing changes on the disk and no address moves: your pages stay intact. You can undo the arrangement with one click right after.", "pixelotter")), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog-actions" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: onClose }, __(first ? "I will arrange them myself" : "Cancel", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-primary", disabled: !chosen.length, onClick: () => onArrange(chosen, total) }, __("Arrange my media", "pixelotter"))));
  }
  function MoveDialog({ folders, count, exclude, onClose, onMove }) {
    let [target, setTarget] = useState(0), [creating, setCreating] = useState(!1), [name, setName] = useState(""), parent = folders.find((f) => f.id === target), canGo = !creating || name.trim() !== "", go = (e) => {
      e && e.preventDefault(), canGo && onMove(target, creating ? name.trim() : "");
    };
    return /* @__PURE__ */ wp.element.createElement(Dialog, { title: sprintf(
      /* translators: %s: number of media */
      _n("Move %s media to\u2026", "Move %s media to\u2026", count, "pixelotter"),
      fmt(count)
    ), onClose }, /* @__PURE__ */ wp.element.createElement("form", { onSubmit: go }, /* @__PURE__ */ wp.element.createElement(FolderPicker, { folders, value: target, onChange: setTarget, rootLabel: __("Unfiled", "pixelotter"), exclude }), creating ? /* @__PURE__ */ wp.element.createElement("div", { className: "pp-newfolder" }, /* @__PURE__ */ wp.element.createElement("label", { className: "pp-field" }, __("Name of the new folder", "pixelotter"), /* @__PURE__ */ wp.element.createElement("input", { type: "text", value: name, onChange: (e) => setName(e.target.value), autoFocus: !0 })), /* @__PURE__ */ wp.element.createElement("p", { className: "pp-note" }, parent ? sprintf(
      /* translators: %s: folder name */
      __("It will be created inside \u201C%s\u201D. Pick another folder above to change that.", "pixelotter"),
      parent.name
    ) : __("It will be created at the top level. Pick a folder above to create it inside.", "pixelotter"))) : MANAGE && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-link-btn", onClick: () => setCreating(!0) }, "+ ", __("New folder", "pixelotter")), /* @__PURE__ */ wp.element.createElement("p", { className: "pp-note" }, __("File addresses do not change.", "pixelotter")), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog-actions" }, creating && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: () => {
      setCreating(!1), setName("");
    } }, __("Choose an existing folder", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: onClose }, __("Cancel", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "submit", className: "pp-primary", disabled: !canGo }, __(creating ? "Create and move" : "Move", "pixelotter")))));
  }
  function NameDialog({ kind, folders, folder, parentDefault, onClose, onSave }) {
    let [name, setName] = useState(kind === "rename" ? folder.name : ""), [parent, setParent] = useState(kind === "new" ? parentDefault : 0), [color, setColor] = useState(kind === "rename" && folder.color ? folder.color : "#3B6FD4"), colors = ["#3B6FD4", "#0E8FC9", "#14A38B", "#2E8B57", "#7CA82B", "#D9A406", "#B7791F", "#E8710A", "#C0392B", "#D6457E", "#7B4FC9", "#4F46E5", "#8A5A3C", "#5B6475", "#2B2F3A"], custom = !colors.includes(color), submit = (e) => {
      e.preventDefault(), name.trim() && onSave(kind, kind === "new" ? { name, parent, color } : { name, color });
    };
    return /* @__PURE__ */ wp.element.createElement(Dialog, { title: __(kind === "new" ? "New folder" : "Rename folder", "pixelotter"), onClose }, /* @__PURE__ */ wp.element.createElement("form", { onSubmit: submit }, /* @__PURE__ */ wp.element.createElement("label", { className: "pp-field" }, __("Name", "pixelotter"), /* @__PURE__ */ wp.element.createElement("input", { type: "text", value: name, onChange: (e) => setName(e.target.value), autoFocus: !0 })), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-field" }, __("Color", "pixelotter"), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-colors" }, colors.map((c) => /* @__PURE__ */ wp.element.createElement("button", { key: c, type: "button", "aria-label": c, "aria-pressed": color === c, className: color === c ? "on" : "", style: { background: c }, onClick: () => setColor(c) })), /* @__PURE__ */ wp.element.createElement("label", { className: "pp-color-custom" + (custom ? " on" : ""), title: __("Custom color", "pixelotter"), style: custom ? { background: color } : void 0 }, /* @__PURE__ */ wp.element.createElement("input", { type: "color", value: /^#[0-9a-fA-F]{6}$/.test(color) ? color : "#3B6FD4", onChange: (e) => setColor(e.target.value.toUpperCase()), "aria-label": __("Custom color", "pixelotter") })))), kind === "new" && /* @__PURE__ */ wp.element.createElement("div", { className: "pp-field" }, __("Inside", "pixelotter"), /* @__PURE__ */ wp.element.createElement(FolderPicker, { folders, value: parent, onChange: setParent, rootLabel: __("Top level", "pixelotter") })), /* @__PURE__ */ wp.element.createElement("div", { className: "pp-dialog-actions" }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "pp-btn", onClick: onClose }, __("Cancel", "pixelotter")), /* @__PURE__ */ wp.element.createElement("button", { type: "submit", className: "pp-primary" }, __(kind === "new" ? "Create folder" : "Save", "pixelotter")))));
  }
  var rootEl = document.getElementById("pixelpup-root");
  rootEl && render(/* @__PURE__ */ wp.element.createElement(App, null), rootEl);
})();
