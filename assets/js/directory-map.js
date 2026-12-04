(function () {
  'use strict';

  var cfg = window.CAD_CONFIG || {};
  var LEAFLET_CSS = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
  var LEAFLET_JS = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
  var CLUSTER_CSS = 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css';
  var CLUSTER_DEF_CSS = 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css';
  var CLUSTER_JS = 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js';

  function loadStylesheet(href) {
    if (document.querySelector('link[href="' + href + '"]')) return;
    var link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    document.head.appendChild(link);
  }

  function loadScript(src) {
    return new Promise(function (resolve, reject) {
      var existing = document.querySelector('script[src="' + src + '"]');
      if (existing) {
        if (existing.dataset.loaded === '1') {
          resolve();
          return;
        }
        existing.addEventListener('load', resolve);
        existing.addEventListener('error', reject);
        return;
      }
      var s = document.createElement('script');
      s.src = src;
      s.defer = true;
      s.addEventListener('load', function () {
        s.dataset.loaded = '1';
        resolve();
      });
      s.addEventListener('error', reject);
      document.head.appendChild(s);
    });
  }

  var leafletReadyPromise = null;
  function ensureLeaflet() {
    if (!leafletReadyPromise) {
      loadStylesheet(LEAFLET_CSS);
      loadStylesheet(CLUSTER_CSS);
      loadStylesheet(CLUSTER_DEF_CSS);
      leafletReadyPromise = loadScript(LEAFLET_JS).then(function () {
        return loadScript(CLUSTER_JS);
      });
    }
    return leafletReadyPromise;
  }

  function escHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function buildPopup(item) {
    var html = '<div style="min-width:190px;font-family:Figtree,sans-serif;">';
    html += '<strong style="color:#162E47;font-size:14px;display:block;margin-bottom:4px;">' + escHtml(item.nom) + '</strong>';
    html += '<span style="font-size:12px;color:#4B647E;display:block;margin-bottom:6px;">' + escHtml(item.type_label) + '</span>';
    if (item.adresse) {
      html += '<span style="font-size:12px;color:#28415B;display:block;margin-bottom:8px;">' + escHtml(item.adresse) + ', ' + escHtml(item.cp) + ' ' + escHtml(item.ville) + '</span>';
    }
    if (item.url) {
      html += '<a href="' + escHtml(item.url) + '" style="color:#B64217;font-weight:600;font-size:12px;text-decoration:none;">Voir la fiche &rarr;</a>';
    }
    html += '</div>';
    return html;
  }

  function createTileLayer(L) {
    var url = cfg.ignTileUrl || 'https://data.geopf.fr/wmts?SERVICE=WMTS&REQUEST=GetTile&VERSION=1.0.0&LAYER=GEOGRAPHICALGRIDSYSTEMS.PLANIGNV2&STYLE=normal&FORMAT=image/png&TILEMATRIXSET=PM&TILEMATRIX={z}&TILEROW={y}&TILECOL={x}';
    return L.tileLayer(url, {
      maxZoom: 18,
      minZoom: 5,
      attribution: '&copy; IGN-F / Géoportail'
    });
  }

  function initMapElement(el) {
    if (el.dataset.cadInit === '1') return;
    el.dataset.cadInit = '1';

    ensureLeaflet().then(function () {
      var L = window.L;
      if (!L) return;

      el.innerHTML = '';
      var mode = el.dataset.mode || 'search';
      var lat = parseFloat(el.dataset.lat || '46.7');
      var lng = parseFloat(el.dataset.lng || '2.4');
      var zoom = parseInt(el.dataset.zoom || (mode === 'fiche' ? '15' : '6'), 10);

      var map = L.map(el, { scrollWheelZoom: false }).setView([lat, lng], zoom);
      createTileLayer(L).addTo(map);

      var clusterGroup = L.markerClusterGroup ? L.markerClusterGroup({ chunkedLoading: true }) : L.layerGroup();
      map.addLayer(clusterGroup);

      if (mode === 'fiche') {
        var single = {
          nom: el.dataset.nom || '',
          type_label: el.dataset.typeLabel || '',
          adresse: el.dataset.adresse || '',
          cp: el.dataset.cp || '',
          ville: el.dataset.ville || '',
          url: ''
        };
        L.marker([lat, lng]).addTo(map).bindPopup(buildPopup(single));
        return;
      }

      var initialMarkers = [];
      if (el.dataset.markers) {
        try {
          initialMarkers = JSON.parse(el.dataset.markers);
        } catch (e) {
          initialMarkers = [];
        }
      }

      function renderMarkers(list, fit) {
        clusterGroup.clearLayers();
        var bounds = [];
        (list || []).forEach(function (item) {
          if (typeof item.lat !== 'number' || typeof item.lng !== 'number') return;
          var m = L.marker([item.lat, item.lng]);
          m.bindPopup(buildPopup(item));
          clusterGroup.addLayer(m);
          bounds.push([item.lat, item.lng]);
        });
        if (fit && bounds.length > 0) {
          map.fitBounds(bounds, { padding: [36, 36], maxZoom: 15 });
        }
      }

      if (initialMarkers.length > 0) {
        renderMarkers(initialMarkers, true);
        // Ville ou résultats de recherche : la carte reflète exactement la liste HTML, sans rechargement au déplacement.
        return;
      }

      if (mode === 'search' && cfg.restUrl) {
        var timer = null;
        var typeFilter = el.dataset.typeFilter || '';

        function loadViewportMarkers() {
          var b = map.getBounds();
          var url = cfg.restUrl + '/markers?min_lat=' + encodeURIComponent(b.getSouth()) +
            '&max_lat=' + encodeURIComponent(b.getNorth()) +
            '&min_lng=' + encodeURIComponent(b.getWest()) +
            '&max_lng=' + encodeURIComponent(b.getEast()) +
            (typeFilter ? '&type=' + encodeURIComponent(typeFilter) : '');
          fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (data) {
              if (data && Array.isArray(data.markers)) {
                renderMarkers(data.markers, false);
              }
            })
            .catch(function () {});
        }

        map.on('moveend', function () {
          clearTimeout(timer);
          timer = setTimeout(loadViewportMarkers, 300);
        });

        if (initialMarkers.length === 0) {
          // Vue nationale sans recherche : charge les points de la zone visible initiale.
          loadViewportMarkers();
        }
      }
    }).catch(function () {});
  }

  function setupLazyMaps() {
    var maps = document.querySelectorAll('.cad-map');
    if (!maps.length) return;

    if (!('IntersectionObserver' in window)) {
      maps.forEach(initMapElement);
      return;
    }

    var obs = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          obs.unobserve(entry.target);
          initMapElement(entry.target);
        }
      });
    }, { rootMargin: '220px' });

    maps.forEach(function (m) { obs.observe(m); });
  }

  function setupAutocomplete() {
    var form = document.querySelector('.cad-search-form');
    if (!form) return;

    var input = form.querySelector('#cad-q');
    var latInput = form.querySelector('#cad-lat');
    var lngInput = form.querySelector('#cad-lng');
    var list = form.querySelector('#cad-suggest');
    if (!input || !latInput || !lngInput || !list) return;

    var timer = null;
    var activeIdx = -1;
    var currentItems = [];

    function closeList() {
      list.innerHTML = '';
      list.hidden = true;
      activeIdx = -1;
    }

    function selectItem(item) {
      input.value = item.label || '';
      latInput.value = item.lat !== null ? String(item.lat) : '';
      lngInput.value = item.lng !== null ? String(item.lng) : '';
      closeList();
    }

    function renderList(items) {
      currentItems = items;
      activeIdx = -1;
      list.innerHTML = '';
      if (!items.length) {
        list.hidden = true;
        return;
      }
      items.forEach(function (item, idx) {
        var li = document.createElement('li');
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', 'false');
        btn.textContent = item.label;
        btn.addEventListener('mousedown', function (e) {
          e.preventDefault();
          selectItem(item);
        });
        li.appendChild(btn);
        list.appendChild(li);
      });
      list.hidden = false;
    }

    function fetchSuggestions(q) {
      var geocodeBase = cfg.banGeocodeUrl || 'https://data.geopf.fr/geocodage/search';
      var url = geocodeBase + '?q=' + encodeURIComponent(q) + '&limit=6';
      fetch(url)
        .then(function (r) { return r.json(); })
        .then(function (json) {
          var features = (json && Array.isArray(json.features)) ? json.features : [];
          var mapped = features.map(function (f) {
            var coords = f.geometry && Array.isArray(f.geometry.coordinates) ? f.geometry.coordinates : [null, null];
            var props = f.properties || {};
            return {
              label: props.label || props.name || q,
              lng: coords[0],
              lat: coords[1]
            };
          }).filter(function (i) { return i.lat !== null && i.lng !== null; });
          renderList(mapped);
        })
        .catch(function () {
          closeList();
        });
    }

    input.addEventListener('input', function () {
      latInput.value = '';
      lngInput.value = '';
      currentItems = [];
      var val = input.value.trim();
      clearTimeout(timer);
      if (val.length < 3) {
        closeList();
        return;
      }
      timer = setTimeout(function () {
        fetchSuggestions(val);
      }, 250);
    });

    input.addEventListener('keydown', function (e) {
      if (list.hidden || !currentItems.length) return;
      var btns = list.querySelectorAll('button');
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = Math.min(btns.length - 1, activeIdx + 1);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = Math.max(0, activeIdx - 1);
      } else if (e.key === 'Enter' && activeIdx >= 0 && currentItems[activeIdx]) {
        e.preventDefault();
        selectItem(currentItems[activeIdx]);
        return;
      } else if (e.key === 'Escape') {
        closeList();
        return;
      } else {
        return;
      }
      btns.forEach(function (b, i) {
        b.setAttribute('aria-selected', i === activeIdx ? 'true' : 'false');
      });
    });

    document.addEventListener('click', function (e) {
      if (!form.contains(e.target)) {
        closeList();
      }
    });

    // Si l'utilisateur soumet directement un CP ou ville sans cliquer dans la liste, tenter une résolution BAN rapide.
    form.addEventListener('submit', function (e) {
      var val = input.value.trim();
      if (!val || (latInput.value && lngInput.value)) {
        return;
      }
      if (currentItems.length > 0 && currentItems[0].lat !== null) {
        latInput.value = String(currentItems[0].lat);
        lngInput.value = String(currentItems[0].lng);
        return;
      }
      // Fallback SSR textuel si aucun lat/lng.
    });
  }

  function setupProgressiveLists() {
    var grids = document.querySelectorAll('[data-cad-paginate]');
    grids.forEach(function (grid) {
      var pageSize = parseInt(grid.dataset.cadPaginate || '9', 10);
      var itemLabel = grid.dataset.cadItemLabel || 'éléments';
      var items = Array.prototype.slice.call(grid.children);
      if (!items.length || !pageSize) return;

      var wrap = document.createElement('div');
      wrap.className = 'cad-paginate-wrap';

      var info = document.createElement('p');
      info.className = 'cad-paginate-info';

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'cad-btn-secondary cad-paginate-btn';

      wrap.appendChild(info);
      wrap.appendChild(btn);
      grid.parentNode.insertBefore(wrap, grid.nextSibling);

      var activeFilter = 'all';
      var shownLimit = pageSize;

      function matchesFilter(el) {
        if (activeFilter === 'all') return true;
        if (activeFilter === 'partenaire') return el.dataset.partenaire === '1';
        return el.dataset.type === activeFilter;
      }

      function render() {
        var matching = items.filter(matchesFilter);
        var visibleCount = 0;

        items.forEach(function (el) {
          el.hidden = true;
        });

        matching.forEach(function (el, idx) {
          if (idx < shownLimit) {
            el.hidden = false;
            visibleCount++;
          }
        });

        var total = matching.length;
        var remaining = Math.max(0, total - visibleCount);
        info.textContent = 'Affichage de ' + visibleCount + ' sur ' + total + ' ' + itemLabel;

        if (total <= pageSize && activeFilter === 'all') {
          wrap.hidden = true;
          return;
        }
        wrap.hidden = false;

        if (remaining > 0) {
          var nextBatch = Math.min(pageSize, remaining);
          btn.textContent = 'Afficher ' + nextBatch + ' de plus';
          btn.dataset.mode = 'more';
          btn.hidden = false;
        } else if (total > pageSize) {
          btn.textContent = 'Réduire la liste';
          btn.dataset.mode = 'less';
          btn.hidden = false;
        } else {
          btn.hidden = true;
        }
      }

      btn.addEventListener('click', function () {
        if (btn.dataset.mode === 'less') {
          shownLimit = pageSize;
        } else {
          shownLimit += pageSize;
        }
        render();
      });

      if (grid.id) {
        var filterBar = document.querySelector('[data-cad-filter-target="#' + grid.id + '"]');
        if (filterBar) {
          var filterBtns = filterBar.querySelectorAll('.cad-filter-btn');
          filterBtns.forEach(function (fBtn) {
            fBtn.addEventListener('click', function () {
              activeFilter = fBtn.dataset.filter || 'all';
              shownLimit = pageSize;
              filterBtns.forEach(function (other) {
                var isActive = other === fBtn;
                other.classList.toggle('is-active', isActive);
                other.setAttribute('aria-pressed', isActive ? 'true' : 'false');
              });
              render();
            });
          });
        }
      }

      render();
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    setupAutocomplete();
    setupLazyMaps();
    setupProgressiveLists();
  });
})();
