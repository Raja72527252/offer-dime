/**
 * DealSite client-side interactions (Phase 1 + Phase 2).
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Auto-dismiss flash alerts after 4 seconds
    const flashAlerts = document.querySelectorAll('.flash-alert');
    flashAlerts.forEach(function (alertEl) {
        setTimeout(function () {
            if (window.bootstrap && window.bootstrap.Alert) {
                const instance = window.bootstrap.Alert.getOrCreateInstance(alertEl);
                instance.close();
            } else {
                alertEl.remove();
            }
        }, 4000);
    });

    // 2. Show / hide password eye button
    const toggleButtons = document.querySelectorAll('[data-toggle-password]');
    toggleButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            btn.setAttribute('title', isHidden ? 'Hide password' : 'Show password');

            const eyeOpen = btn.querySelector('.icon-eye-open');
            const eyeClosed = btn.querySelector('.icon-eye-closed');
            if (eyeOpen && eyeClosed) {
                eyeOpen.classList.toggle('d-none', isHidden);
                eyeClosed.classList.toggle('d-none', !isHidden);
            }
        });
    });

    // 3. Mobile search bar toggle
    const mobileSearchToggle = document.getElementById('mobileSearchToggle');
    const mobileSearchBar = document.getElementById('mobileSearchBar');
    if (mobileSearchToggle && mobileSearchBar) {
        mobileSearchToggle.addEventListener('click', function () {
            mobileSearchBar.classList.toggle('d-none');
            if (!mobileSearchBar.classList.contains('d-none')) {
                const input = mobileSearchBar.querySelector('input');
                if (input) input.focus();
            }
        });
    }

    // 4. Track clicks on non-tag (e.g. Cuelinks) "Get Deal" buttons via sendBeacon (delegated for infinite scroll)
    document.addEventListener('click', function (e) {
        const link = e.target.closest('[data-track-url]');
        if (!link) return;
        const trackUrl = link.getAttribute('data-track-url');
        if (!trackUrl) return;
        if (navigator.sendBeacon) {
            navigator.sendBeacon(trackUrl);
        } else {
            fetch(trackUrl, { method: 'GET', keepalive: true }).catch(function () {});
        }
    });

    // 5. Coupon Copy button on deal detail page
    document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-copy-target');
            const target = targetId ? document.getElementById(targetId) : null;
            if (!target) return;

            const codeText = target.textContent.trim();
            if (!codeText) return;

            const markCopied = function () {
                const original = btn.textContent;
                btn.textContent = 'Copied!';
                btn.classList.remove('btn-outline-secondary');
                btn.classList.add('btn-success');
                setTimeout(function () {
                    btn.textContent = original;
                    btn.classList.remove('btn-success');
                    btn.classList.add('btn-outline-secondary');
                }, 2000);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(codeText).then(markCopied).catch(function () {});
            } else {
                const tmp = document.createElement('textarea');
                tmp.value = codeText;
                document.body.appendChild(tmp);
                tmp.select();
                document.execCommand('copy');
                document.body.removeChild(tmp);
                markCopied();
            }
        });
    });

    // 5b. Copy direct text/URL button (e.g. Share Copy Link)
    document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const text = btn.getAttribute('data-copy-text') || window.location.href;
            const markCopied = function () {
                const orig = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(function () { btn.textContent = orig; }, 2000);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(markCopied).catch(function () {});
            }
        });
    });

    // 6. Post Deal page helpers (auto-select store, live % off, drag-drop image, desc counter)
    const dealUrlInput = document.getElementById('dealUrl');
    const dealStoreSelect = document.getElementById('dealStore');
    if (dealUrlInput && dealStoreSelect && Array.isArray(window.DEAL_STORES)) {
        const autoDetectStore = function () {
            const raw = dealUrlInput.value.trim();
            if (!raw) return;
            try {
                const parsed = new URL(raw);
                const host = parsed.hostname.toLowerCase().replace(/^www\./, '');
                for (let i = 0; i < window.DEAL_STORES.length; i++) {
                    const st = window.DEAL_STORES[i];
                    const domain = (st.domain || '').toLowerCase().replace(/^www\./, '');
                    if (domain && (host === domain || host.endsWith('.' + domain))) {
                        dealStoreSelect.value = String(st.id);
                        break;
                    }
                }
            } catch (e) {
                // Ignore incomplete URLs while typing
            }
        };
        dealUrlInput.addEventListener('input', autoDetectStore);
        dealUrlInput.addEventListener('paste', function () {
            setTimeout(autoDetectStore, 10);
        });
    }

    const priceInput = document.getElementById('dealPrice');
    const mrpInput = document.getElementById('dealMrp');
    const discountBadge = document.getElementById('liveDiscountBadge');
    if (priceInput && mrpInput && discountBadge) {
        const updateDiscount = function () {
            const p = parseFloat(priceInput.value);
            const m = parseFloat(mrpInput.value);
            if (!isNaN(p) && !isNaN(m) && m > 0 && m > p && p >= 0) {
                const pct = Math.round(((m - p) / m) * 100);
                if (pct > 0) {
                    discountBadge.textContent = pct + '% off';
                    discountBadge.classList.remove('d-none');
                    return;
                }
            }
            discountBadge.classList.add('d-none');
        };
        priceInput.addEventListener('input', updateDiscount);
        mrpInput.addEventListener('input', updateDiscount);
        updateDiscount();
    }

    const catSelect = document.getElementById('dealCategory');
    const priceReqStar = document.getElementById('priceReqStar');
    if (catSelect && priceReqStar) {
        const syncFreebieStar = function () {
            const selected = catSelect.options[catSelect.selectedIndex];
            const isFreebies = selected && selected.getAttribute('data-slug') === 'freebies';
            priceReqStar.classList.toggle('d-none', !!isFreebies);
        };
        catSelect.addEventListener('change', syncFreebieStar);
        syncFreebieStar();
    }

    const descInput = document.getElementById('dealDesc');
    const descCounter = document.getElementById('descCounter');
    if (descInput && descCounter) {
        const updateCounter = function () {
            descCounter.textContent = descInput.value.length + ' / 3000';
        };
        descInput.addEventListener('input', updateCounter);
        updateCounter();
    }

    const dropZone = document.getElementById('imageDropZone');
    const fileInput = document.getElementById('dealImage');
    const chooseBtn = document.getElementById('chooseImageBtn');
    const addMoreBtn = document.getElementById('addMoreImagesBtn');
    const dropPrompt = document.getElementById('imageDropPrompt');
    const previewWrap = document.getElementById('imagePreviewWrap');
    const previewList = document.getElementById('imagePreviewList');
    const removeBtn = document.getElementById('removeImageBtn');

    if (dropZone && fileInput && dropPrompt && previewWrap && previewList && removeBtn) {
        let selectedFiles = [];

        const syncInputFiles = function () {
            const dt = new DataTransfer();
            selectedFiles.forEach(function (f) { dt.items.add(f); });
            fileInput.files = dt.files;
        };

        const renderPreviews = function () {
            previewList.innerHTML = '';
            if (selectedFiles.length === 0) {
                previewWrap.classList.add('d-none');
                dropPrompt.classList.remove('d-none');
                return;
            }
            dropPrompt.classList.add('d-none');
            previewWrap.classList.remove('d-none');

            selectedFiles.forEach(function (file, idx) {
                const card = document.createElement('div');
                card.className = 'position-relative border rounded-3 bg-white p-1';
                card.style.width = '92px';
                card.style.height = '92px';

                const img = document.createElement('img');
                img.alt = 'Preview ' + (idx + 1);
                img.style.width = '100%';
                img.style.height = '100%';
                img.style.objectFit = 'contain';
                card.appendChild(img);

                if (idx === 0) {
                    const badge = document.createElement('span');
                    badge.className = 'badge text-bg-primary position-absolute bottom-0 start-0 m-1';
                    badge.style.fontSize = '0.62rem';
                    badge.textContent = 'Cover';
                    card.appendChild(badge);
                }

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-danger btn-sm position-absolute top-0 end-0 m-1 py-0 px-1';
                delBtn.style.fontSize = '0.7rem';
                delBtn.style.lineHeight = '1.2';
                delBtn.innerHTML = '&times;';
                delBtn.title = 'Remove image';
                delBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    selectedFiles.splice(idx, 1);
                    syncInputFiles();
                    renderPreviews();
                });
                card.appendChild(delBtn);

                previewList.appendChild(card);

                const reader = new FileReader();
                reader.onload = function (ev) {
                    img.src = String(ev.target.result || '');
                };
                reader.readAsDataURL(file);
            });
        };

        const addFiles = function (fileList) {
            if (!fileList) return;
            Array.from(fileList).forEach(function (file) {
                if (selectedFiles.length >= 6) return;
                if (!file.type || file.type.startsWith('image/')) {
                    selectedFiles.push(file);
                }
            });
            syncInputFiles();
            renderPreviews();
        };

        const clearFiles = function () {
            selectedFiles = [];
            syncInputFiles();
            renderPreviews();
        };

        if (chooseBtn) {
            chooseBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                fileInput.click();
            });
        }

        if (addMoreBtn) {
            addMoreBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                fileInput.click();
            });
        }

        dropZone.addEventListener('click', function () {
            if (previewWrap.classList.contains('d-none')) {
                fileInput.click();
            }
        });

        fileInput.addEventListener('change', function () {
            if (fileInput.files && fileInput.files.length > 0) {
                addFiles(fileInput.files);
            }
        });

        removeBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            clearFiles();
        });

        dropZone.addEventListener('dragover', function (e) {
            e.preventDefault();
            dropZone.classList.add('drag-over');
        });

        dropZone.addEventListener('dragleave', function () {
            dropZone.classList.remove('drag-over');
        });

        dropZone.addEventListener('drop', function (e) {
            e.preventDefault();
            dropZone.classList.remove('drag-over');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                addFiles(e.dataTransfer.files);
            }
        });
    }

    // 7. AJAX Hot / Cold Voting (delegated so infinite-scroll deals work too)
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const voteUrlMeta = document.querySelector('meta[name="vote-url"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';
    const voteUrl = voteUrlMeta ? voteUrlMeta.getAttribute('content') || '' : '';

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.vote-btn');
        if (!btn || !voteUrl) return;
        const dealId = btn.getAttribute('data-deal-id');
        const val = btn.getAttribute('data-vote');
        if (!dealId || !val) return;

        btn.disabled = true;
        const body = new URLSearchParams();
        body.append('deal_id', dealId);
        body.append('value', val);
        body.append('csrf_token', csrfToken);

        fetch(voteUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-CSRF-Token': csrfToken
            },
            body: body.toString()
        })
            .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
            .then(function (result) {
                const data = result.data || {};
                if (result.status === 401 && data.login_url) {
                    if (typeof window.openOfferDimeAuthModal === 'function') {
                        window.openOfferDimeAuthModal('login', window.location.pathname + window.location.search);
                    } else {
                        window.location.href = data.login_url;
                    }
                    return;
                }
                if (!data.success) {
                    alert(data.message || 'Vote failed.');
                    return;
                }

                // Update all matching widgets for this deal on the page
                document.querySelectorAll('.vote-widget[data-deal-id="' + dealId + '"]').forEach(function (widget) {
                    const upBtn = widget.querySelector('.vote-up');
                    const downBtn = widget.querySelector('.vote-down');
                    const heatEl = widget.querySelector('[data-heat-display]');

                    if (upBtn) upBtn.classList.toggle('active', data.user_vote === 1);
                    if (downBtn) downBtn.classList.toggle('active', data.user_vote === -1);

                    if (heatEl) {
                        const h = Number(data.heat || 0);
                        heatEl.classList.remove('heat-hot', 'heat-cold', 'heat-neutral');
                        if (h > 0) {
                            heatEl.textContent = h + '° 🔥';
                            heatEl.classList.add('heat-hot');
                        } else if (h < 0) {
                            heatEl.textContent = h + '° ❄️';
                            heatEl.classList.add('heat-cold');
                        } else {
                            heatEl.textContent = '0°';
                            heatEl.classList.add('heat-neutral');
                        }
                    }
                });
            })
            .catch(function () {
                alert('Network error. Please try again.');
            })
            .finally(function () {
                btn.disabled = false;
            });
    });

    // 8. AJAX Report Deal (Phase 4)
    const reportFeedback = document.getElementById('reportFeedback');
    document.querySelectorAll('.report-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const reportUrl = btn.getAttribute('data-report-url');
            const dealId = btn.getAttribute('data-deal-id');
            const reason = btn.getAttribute('data-reason');
            if (!reportUrl || !dealId || !reason) return;

            const body = new URLSearchParams();
            body.append('deal_id', dealId);
            body.append('reason', reason);
            body.append('csrf_token', csrfToken);

            fetch(reportUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-CSRF-Token': csrfToken
                },
                body: body.toString()
            })
                .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                .then(function (result) {
                    const data = result.data || {};
                    if (result.status === 401 && data.login_url) {
                        if (typeof window.openOfferDimeAuthModal === 'function') {
                            window.openOfferDimeAuthModal('login', window.location.pathname + window.location.search);
                        } else {
                            window.location.href = data.login_url;
                        }
                        return;
                    }
                    if (reportFeedback) {
                        reportFeedback.textContent = data.message || 'Done';
                        reportFeedback.classList.remove('d-none', 'text-success', 'text-danger');
                        reportFeedback.classList.add(data.success ? 'text-success' : 'text-danger');
                    } else if (data.message) {
                        alert(data.message);
                    }
                    if (data.auto_expired) {
                        setTimeout(function () { window.location.reload(); }, 1200);
                    }
                })
                .catch(function () {
                    if (reportFeedback) {
                        reportFeedback.textContent = 'Could not submit report.';
                        reportFeedback.classList.remove('d-none', 'text-success');
                        reportFeedback.classList.add('text-danger');
                    }
                });
        });
    });

    // 9. Comment reply toggle buttons (Phase 4)
    document.querySelectorAll('.reply-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-reply-target');
            const form = targetId ? document.getElementById(targetId) : null;
            if (!form) return;
            form.classList.toggle('d-none');
            if (!form.classList.contains('d-none')) {
                const input = form.querySelector('input[name="body"]');
                if (input) input.focus();
            }
        });
    });

    // 10. AJAX Bookmark Toggle (delegated)
    const bookmarkUrlMeta = document.querySelector('meta[name="bookmark-url"]');
    const bookmarkUrl = bookmarkUrlMeta ? bookmarkUrlMeta.getAttribute('content') || '' : '';

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-bookmark-deal]');
        if (!btn || !bookmarkUrl) return;
        const dealId = btn.getAttribute('data-bookmark-deal');
        if (!dealId) return;

        btn.disabled = true;
        const body = new URLSearchParams();
        body.append('deal_id', dealId);
        body.append('csrf_token', csrfToken);

        fetch(bookmarkUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-CSRF-Token': csrfToken
            },
            body: body.toString()
        })
            .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
            .then(function (result) {
                const data = result.data || {};
                if (result.status === 401 && data.login_url) {
                    if (typeof window.openOfferDimeAuthModal === 'function') {
                        window.openOfferDimeAuthModal('login', window.location.pathname + window.location.search);
                    } else {
                        window.location.href = data.login_url;
                    }
                    return;
                }
                if (!data.success) {
                    alert(data.message || 'Could not update bookmark.');
                    return;
                }
                document.querySelectorAll('[data-bookmark-deal="' + dealId + '"]').forEach(function (b) {
                    b.classList.toggle('active', !!data.bookmarked);
                    b.setAttribute('title', data.bookmarked ? 'Remove bookmark' : 'Save bookmark');
                    const svg = b.querySelector('svg');
                    if (svg) svg.setAttribute('fill', data.bookmarked ? 'currentColor' : 'none');
                });
            })
            .catch(function () {
                alert('Network error. Please try again.');
            })
            .finally(function () {
                btn.disabled = false;
            });
    });

    // 11. Make entire deal card clickable (delegated so infinite-scroll cards work too)
    document.addEventListener('click', function (e) {
        const card = e.target.closest('.deal-card-clickable[data-deal-href]');
        if (!card) return;
        if (e.target.closest('a, button, input, select, textarea, .vote-widget, .coupon-chip')) {
            return;
        }
        const selection = window.getSelection ? window.getSelection().toString() : '';
        if (selection && selection.length > 0) {
            return;
        }
        const href = card.getAttribute('data-deal-href');
        if (!href) return;
        if (e.ctrlKey || e.metaKey || e.button === 1) {
            window.open(href, '_blank', 'noopener');
        } else {
            window.location.href = href;
        }
    });

    // 12. Flipkart-style multi-image gallery on single deal page
    document.querySelectorAll('[data-deal-gallery]').forEach(function (gallery) {
        const mainImg = gallery.querySelector('#dealMainImage');
        const counterEl = gallery.querySelector('#dealGalleryCounter');
        const thumbs = Array.from(gallery.querySelectorAll('.deal-gallery-thumb'));
        if (!mainImg || thumbs.length === 0) return;

        let activeIndex = 0;

        const setSlide = function (idx) {
            if (idx < 0) idx = thumbs.length - 1;
            if (idx >= thumbs.length) idx = 0;
            activeIndex = idx;

            const activeBtn = thumbs[idx];
            const src = activeBtn.getAttribute('data-gallery-src');
            if (src && mainImg.getAttribute('src') !== src) {
                mainImg.setAttribute('src', src);
            }

            thumbs.forEach(function (btn, i) {
                const isSel = i === idx;
                btn.classList.toggle('active', isSel);
                btn.setAttribute('aria-selected', isSel ? 'true' : 'false');
            });

            if (counterEl) {
                counterEl.textContent = (idx + 1) + ' / ' + thumbs.length;
            }
        };

        thumbs.forEach(function (btn, i) {
            btn.addEventListener('mouseenter', function () {
                setSlide(i);
            });
            btn.addEventListener('click', function () {
                setSlide(i);
            });
        });

        const prevBtn = gallery.querySelector('[data-gallery-prev]');
        const nextBtn = gallery.querySelector('[data-gallery-next]');
        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                setSlide(activeIndex - 1);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                setSlide(activeIndex + 1);
            });
        }
    });

    // 13. Hottest Deals Today auto-scroll carousel
    document.querySelectorAll('[data-hottest-carousel]').forEach(function (carousel) {
        const track = carousel.querySelector('[data-hottest-track]');
        if (!track) return;

        const prevBtn = carousel.querySelector('[data-hottest-prev]');
        const nextBtn = carousel.querySelector('[data-hottest-next]');
        let paused = false;

        const getStep = function () {
            const firstCard = track.querySelector('.hottest-mini-card');
            return firstCard ? (firstCard.getBoundingClientRect().width + 12) : 242;
        };

        const scrollNext = function () {
            if (track.scrollWidth <= track.clientWidth + 4) return;
            const atEnd = (track.scrollLeft + track.clientWidth) >= (track.scrollWidth - 8);
            if (atEnd) {
                track.scrollTo({ left: 0, behavior: 'smooth' });
            } else {
                track.scrollBy({ left: getStep(), behavior: 'smooth' });
            }
        };

        const scrollPrev = function () {
            if (track.scrollLeft <= 8) {
                track.scrollTo({ left: track.scrollWidth, behavior: 'smooth' });
            } else {
                track.scrollBy({ left: -getStep(), behavior: 'smooth' });
            }
        };

        if (nextBtn) nextBtn.addEventListener('click', scrollNext);
        if (prevBtn) prevBtn.addEventListener('click', scrollPrev);

        carousel.addEventListener('mouseenter', function () { paused = true; });
        carousel.addEventListener('mouseleave', function () { paused = false; });
        carousel.addEventListener('touchstart', function () { paused = true; }, { passive: true });
        carousel.addEventListener('touchend', function () { setTimeout(function () { paused = false; }, 1500); }, { passive: true });

        setInterval(function () {
            if (!paused && !document.hidden) {
                scrollNext();
            }
        }, 2800);
    });

    // 14. Infinite Scroll Deals Loader (strictly non-repeating) + Floating Footer & Top Buttons
    let infiniteScrollPaused = false;
    const feedContainer = document.querySelector('[data-infinite-feed]');
    const feedLoader = document.getElementById('feedScrollLoader');
    const feedSentinel = document.getElementById('feedScrollSentinel');

    if (feedContainer && feedSentinel) {
        const apiBase = feedContainer.getAttribute('data-feed-api') || '';
        let nextPage = parseInt(feedContainer.getAttribute('data-next-page') || '2', 10);
        let hasMoreFeed = feedContainer.getAttribute('data-has-more') !== '0';
        let isLoadingFeed = false;
        let feedObserver = null;

        const stopInfiniteFeed = function () {
            hasMoreFeed = false;
            if (feedObserver) {
                feedObserver.disconnect();
            }
            if (feedLoader) feedLoader.classList.add('d-none');
        };

        const loadMoreDeals = function () {
            if (!hasMoreFeed || isLoadingFeed || infiniteScrollPaused || !apiBase) return;
            isLoadingFeed = true;
            if (feedLoader) feedLoader.classList.remove('d-none');

            const sep = apiBase.indexOf('?') !== -1 ? '&' : '?';
            fetch(apiBase + sep + 'page=' + nextPage, { credentials: 'same-origin' })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) {
                    if (!data || !data.success || !data.html) {
                        stopInfiniteFeed();
                        return;
                    }
                    const tmp = document.createElement('div');
                    tmp.innerHTML = data.html;
                    while (tmp.firstElementChild) {
                        const node = tmp.firstElementChild;
                        const did = node.getAttribute ? node.getAttribute('data-deal-id') : null;
                        if (did && feedContainer.querySelector('article[data-deal-id="' + did + '"]')) {
                            node.remove();
                            continue;
                        }
                        feedContainer.appendChild(node);
                    }
                    if (data.has_more === false) {
                        stopInfiniteFeed();
                    } else {
                        nextPage = parseInt(data.next_page || (nextPage + 1), 10);
                    }
                })
                .catch(function () {})
                .finally(function () {
                    isLoadingFeed = false;
                    if (feedLoader) feedLoader.classList.add('d-none');
                });
        };

        if (!hasMoreFeed) {
            stopInfiniteFeed();
        } else if ('IntersectionObserver' in window) {
            feedObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        loadMoreDeals();
                    }
                });
            }, { rootMargin: '420px 0px' });
            feedObserver.observe(feedSentinel);
        } else {
            window.addEventListener('scroll', function () {
                if (!hasMoreFeed) return;
                const nearBottom = (window.innerHeight + window.scrollY) >= (document.body.offsetHeight - 450);
                if (nearBottom) loadMoreDeals();
            }, { passive: true });
        }
    }

    // 15. Floating Footer (Bottom-Left) & Back to Top (Bottom-Right) Buttons
    const footerBtn = document.getElementById('scrollToFooterBtn');
    const topBtn = document.getElementById('scrollToTopBtn');
    const siteFooter = document.getElementById('siteFooter');

    const syncFloatingBtns = function () {
        const show = window.scrollY > 220;
        if (footerBtn) footerBtn.classList.toggle('is-visible', show);
        if (topBtn) topBtn.classList.toggle('is-visible', show);
    };

    window.addEventListener('scroll', syncFloatingBtns, { passive: true });
    syncFloatingBtns();

    if (footerBtn && siteFooter) {
        footerBtn.addEventListener('click', function () {
            infiniteScrollPaused = true;
            siteFooter.scrollIntoView({ behavior: 'smooth', block: 'start' });
            setTimeout(function () {
                infiniteScrollPaused = false;
            }, 1400);
        });
    }

    if (topBtn) {
        topBtn.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    // 16. Unified Auth Popup Modal (Login, Google Register/Login, Gmail OTP Forgot Password)
    const authModalEl = document.getElementById('authModal');
    const authApiMeta = document.querySelector('meta[name="auth-api-url"]');
    const authApiUrl = authApiMeta ? (authApiMeta.getAttribute('content') || '') : '';

    if (authModalEl && window.bootstrap && window.bootstrap.Modal) {
        const authModalInstance = window.bootstrap.Modal.getOrCreateInstance(authModalEl);
        const modalTitleEl = document.getElementById('authModalLabel');
        const modalSubEl = document.getElementById('authModalSubtitle');
        const tabNavEl = document.getElementById('authModalTabNav');
        const alertEl = document.getElementById('authModalAlert');
        const panels = authModalEl.querySelectorAll('[data-auth-panel]');
        const tabBtns = authModalEl.querySelectorAll('#authModalTabNav [data-auth-switch]');

        const loginForm = document.getElementById('authLoginForm');
        const loginPassWrap = document.getElementById('authLoginPasswordWrap');
        const loginOtpWrap = document.getElementById('authLoginOtpWrap');
        const loginMethodBtns = authModalEl.querySelectorAll('#authLoginMethodNav [data-login-method]');
        const loginOtpSendForm = document.getElementById('authLoginOtpSendForm');
        const loginOtpVerifyForm = document.getElementById('authLoginOtpVerifyForm');
        const loginOtpEmailInput = document.getElementById('modalLoginOtpEmail');
        const loginOtpEmailDisplay = document.getElementById('loginOtpEmailDisplay');
        const loginOtpChangeBtn = document.getElementById('loginOtpChangeEmailBtn');
        const loginOtpResendBtn = document.getElementById('loginOtpResendBtn');
        const registerForm = document.getElementById('authRegisterForm');
        const forgotSendForm = document.getElementById('authForgotSendForm');
        const forgotResetForm = document.getElementById('authForgotResetForm');
        const forgotEmailInput = document.getElementById('modalForgotEmail');
        const forgotEmailDisplay = document.getElementById('forgotEmailDisplay');
        const forgotChangeBtn = document.getElementById('forgotChangeEmailBtn');
        const forgotResendBtn = document.getElementById('forgotResendOtpBtn');

        let currentAuthNext = '';
        let activeForgotEmail = '';
        let activeLoginOtpEmail = '';

        const switchLoginMethod = function (method) {
            if (!['password', 'otp'].includes(method)) method = 'password';
            clearAuthAlert();
            if (loginPassWrap) loginPassWrap.classList.toggle('d-none', method !== 'password');
            if (loginOtpWrap) loginOtpWrap.classList.toggle('d-none', method !== 'otp');
            loginMethodBtns.forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-login-method') === method);
            });
        };

        const showAuthAlert = function (type, msg) {
            if (!alertEl) return;
            alertEl.classList.remove('d-none', 'alert-danger', 'alert-success', 'alert-info', 'alert-warning');
            const cls = type === 'success' ? 'alert-success' : (type === 'info' ? 'alert-info' : 'alert-danger');
            alertEl.classList.add(cls);
            alertEl.textContent = msg;
        };

        const clearAuthAlert = function () {
            if (!alertEl) return;
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        };

        const syncGoogleLinks = function () {
            authModalEl.querySelectorAll('[data-google-oauth-link]').forEach(function (link) {
                const baseHref = link.getAttribute('data-base-href') || link.getAttribute('href') || '';
                if (!link.getAttribute('data-base-href')) {
                    link.setAttribute('data-base-href', baseHref.split('?')[0]);
                }
                const cleanBase = link.getAttribute('data-base-href');
                link.setAttribute('href', currentAuthNext ? (cleanBase + '?next=' + encodeURIComponent(currentAuthNext)) : cleanBase);
            });
        };

        const switchAuthMode = function (mode, keepAlert) {
            if (!['login', 'register', 'forgot'].includes(mode)) mode = 'login';
            if (!keepAlert) clearAuthAlert();

            panels.forEach(function (p) {
                p.classList.toggle('d-none', p.getAttribute('data-auth-panel') !== mode);
            });

            if (tabNavEl) {
                tabNavEl.classList.toggle('d-none', mode === 'forgot');
            }
            tabBtns.forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-auth-switch') === mode);
            });

            if (modalTitleEl && modalSubEl) {
                if (mode === 'register') {
                    modalTitleEl.textContent = 'Create Your Account';
                    modalSubEl.textContent = 'Continue with Google or email & earn +50 Dimes';
                } else if (mode === 'forgot') {
                    modalTitleEl.textContent = 'Reset Password via Gmail OTP';
                    modalSubEl.textContent = 'Verify your 6-digit Gmail OTP to set a new password';
                } else {
                    modalTitleEl.textContent = 'Welcome Back';
                    modalSubEl.textContent = 'Sign in with Google or your OfferDime account';
                }
            }
        };

        window.openOfferDimeAuthModal = function (mode, nextPath) {
            currentAuthNext = (typeof nextPath === 'string' && nextPath.startsWith('/') && !nextPath.startsWith('//')) ? nextPath : '';
            syncGoogleLinks();
            switchAuthMode(mode || 'login', false);

            const mobileOffcanvasEl = document.getElementById('mobileMenu');
            if (mobileOffcanvasEl && mobileOffcanvasEl.classList.contains('show')) {
                const oc = window.bootstrap.Offcanvas.getInstance(mobileOffcanvasEl);
                if (oc) oc.hide();
            }
            authModalInstance.show();
        };

        document.addEventListener('click', function (e) {
            const trigger = e.target.closest('[data-open-auth]');
            if (trigger) {
                e.preventDefault();
                const mode = trigger.getAttribute('data-open-auth') || 'login';
                const nextAttr = trigger.getAttribute('data-auth-next') || '';
                window.openOfferDimeAuthModal(mode, nextAttr);
                return;
            }

            const switcher = e.target.closest('#authModal [data-auth-switch]');
            if (switcher) {
                e.preventDefault();
                switchAuthMode(switcher.getAttribute('data-auth-switch') || 'login', false);
                return;
            }

            const loginMethodBtn = e.target.closest('#authModal [data-login-method]');
            if (loginMethodBtn) {
                e.preventDefault();
                switchLoginMethod(loginMethodBtn.getAttribute('data-login-method') || 'password');
                return;
            }

            const unconfBtn = e.target.closest('[data-google-unconfigured]');
            if (unconfBtn) {
                e.preventDefault();
                showAuthAlert('info', 'Google Sign-In is almost ready — add your Google Client ID & Client Secret in Admin Panel → Settings.');
            }
        });

        const postAuthForm = function (formEl, actionName, extraData) {
            if (!authApiUrl) return Promise.reject(new Error('Auth API URL missing.'));
            const submitBtn = formEl ? formEl.querySelector('button[type="submit"]') : null;
            const origText = submitBtn ? (submitBtn.getAttribute('data-submit-label') || submitBtn.textContent) : '';

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Please wait...';
            }

            const fd = formEl ? new FormData(formEl) : new FormData();
            fd.set('action', actionName);
            fd.set('csrf_token', csrfToken);
            if (currentAuthNext) fd.set('next', currentAuthNext);
            if (extraData) {
                Object.keys(extraData).forEach(function (k) { fd.set(k, extraData[k]); });
            }

            return fetch(authApiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: new URLSearchParams(fd)
            })
                .then(function (res) { return res.json(); })
                .finally(function () {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = origText;
                    }
                });
        };

        if (loginForm) {
            loginForm.addEventListener('submit', function (e) {
                e.preventDefault();
                clearAuthAlert();
                postAuthForm(loginForm, 'login')
                    .then(function (data) {
                        if (!data || !data.success) {
                            showAuthAlert('error', (data && data.message) || 'Login failed.');
                            return;
                        }
                        showAuthAlert('success', data.message || 'Logged in!');
                        window.location.href = data.redirect_to || window.location.href;
                    })
                    .catch(function () {
                        showAuthAlert('error', 'Network error. Please try again.');
                    });
            });
        }

        const sendLoginOtp = function (emailVal) {
            clearAuthAlert();
            activeLoginOtpEmail = (emailVal || '').trim().toLowerCase();
            return postAuthForm(loginOtpSendForm, 'login_send_otp', { email: activeLoginOtpEmail })
                .then(function (data) {
                    if (!data || !data.success) {
                        showAuthAlert('error', (data && data.message) || 'Could not send login OTP.');
                        return;
                    }
                    if (loginOtpEmailDisplay) loginOtpEmailDisplay.textContent = activeLoginOtpEmail;
                    if (loginOtpSendForm) loginOtpSendForm.classList.add('d-none');
                    if (loginOtpVerifyForm) loginOtpVerifyForm.classList.remove('d-none');
                    showAuthAlert('success', data.message || 'OTP sent to your Gmail!');
                    const codeEl = document.getElementById('modalLoginOtpCode');
                    if (codeEl) codeEl.focus();
                })
                .catch(function () {
                    showAuthAlert('error', 'Network error while sending OTP.');
                });
        };

        if (loginOtpSendForm) {
            loginOtpSendForm.addEventListener('submit', function (e) {
                e.preventDefault();
                sendLoginOtp(loginOtpEmailInput ? loginOtpEmailInput.value : '');
            });
        }

        if (loginOtpResendBtn) {
            loginOtpResendBtn.addEventListener('click', function () {
                if (activeLoginOtpEmail) {
                    sendLoginOtp(activeLoginOtpEmail);
                }
            });
        }

        if (loginOtpChangeBtn) {
            loginOtpChangeBtn.addEventListener('click', function () {
                clearAuthAlert();
                if (loginOtpVerifyForm) loginOtpVerifyForm.classList.add('d-none');
                if (loginOtpSendForm) loginOtpSendForm.classList.remove('d-none');
            });
        }

        if (loginOtpVerifyForm) {
            loginOtpVerifyForm.addEventListener('submit', function (e) {
                e.preventDefault();
                clearAuthAlert();
                postAuthForm(loginOtpVerifyForm, 'login_verify_otp', { email: activeLoginOtpEmail })
                    .then(function (data) {
                        if (!data || !data.success) {
                            showAuthAlert('error', (data && data.message) || 'Invalid OTP.');
                            return;
                        }
                        showAuthAlert('success', data.message || 'Logged in!');
                        window.location.href = data.redirect_to || window.location.href;
                    })
                    .catch(function () {
                        showAuthAlert('error', 'Network error. Please try again.');
                    });
            });
        }

        if (registerForm) {
            const regRequireOtp = registerForm.getAttribute('data-require-otp') === '1';
            const regOtpWrap = document.getElementById('modalRegOtpWrap');
            const regOtpInput = document.getElementById('modalRegOtp');
            const regSubmitBtn = document.getElementById('modalRegSubmitBtn');
            const regResendBtn = document.getElementById('modalRegResendOtpBtn');
            let regOtpSent = false;

            const requestRegOtp = function () {
                const termsBox = document.getElementById('modalRegTerms');
                const extra = { terms: (termsBox && termsBox.checked) ? '1' : '0' };
                return postAuthForm(registerForm, 'register_send_otp', extra)
                    .then(function (data) {
                        if (!data || !data.success) {
                            showAuthAlert('error', (data && data.message) || 'Could not send verification OTP.');
                            return;
                        }
                        regOtpSent = true;
                        if (regOtpWrap) regOtpWrap.classList.remove('d-none');
                        if (regSubmitBtn) {
                            regSubmitBtn.setAttribute('data-submit-label', 'Verify OTP & Create Account');
                            regSubmitBtn.textContent = 'Verify OTP & Create Account';
                        }
                        showAuthAlert('success', data.message || 'Verification OTP sent to your email.');
                        if (regOtpInput) regOtpInput.focus();
                    })
                    .catch(function () {
                        showAuthAlert('error', 'Network error while sending OTP.');
                    });
            };

            const regEmailInput = document.getElementById('modalRegEmail');
            if (regEmailInput && regRequireOtp) {
                regEmailInput.addEventListener('input', function () {
                    if (regOtpSent) {
                        regOtpSent = false;
                        if (regOtpWrap) regOtpWrap.classList.add('d-none');
                        if (regOtpInput) regOtpInput.value = '';
                        if (regSubmitBtn) {
                            regSubmitBtn.setAttribute('data-submit-label', 'Send Verification OTP');
                            regSubmitBtn.textContent = 'Send Verification OTP';
                        }
                    }
                });
            }

            if (regResendBtn) {
                regResendBtn.addEventListener('click', function () {
                    clearAuthAlert();
                    requestRegOtp();
                });
            }

            registerForm.addEventListener('submit', function (e) {
                e.preventDefault();
                clearAuthAlert();
                if (regRequireOtp && !regOtpSent) {
                    requestRegOtp();
                    return;
                }
                const termsBox = document.getElementById('modalRegTerms');
                const extra = { terms: (termsBox && termsBox.checked) ? '1' : '0' };
                postAuthForm(registerForm, 'register', extra)
                    .then(function (data) {
                        if (!data || !data.success) {
                            showAuthAlert('error', (data && data.message) || 'Registration failed.');
                            return;
                        }
                        showAuthAlert('success', data.message || 'Account created!');
                        window.location.href = data.redirect_to || window.location.href;
                    })
                    .catch(function () {
                        showAuthAlert('error', 'Network error. Please try again.');
                    });
            });
        }

        const sendForgotOtp = function (emailVal) {
            clearAuthAlert();
            activeForgotEmail = (emailVal || '').trim().toLowerCase();
            return postAuthForm(forgotSendForm, 'forgot_send_otp', { email: activeForgotEmail })
                .then(function (data) {
                    if (!data || !data.success) {
                        showAuthAlert('error', (data && data.message) || 'Could not send OTP.');
                        return;
                    }
                    if (forgotEmailDisplay) forgotEmailDisplay.textContent = activeForgotEmail;
                    if (forgotSendForm) forgotSendForm.classList.add('d-none');
                    if (forgotResetForm) forgotResetForm.classList.remove('d-none');
                    showAuthAlert('success', data.message || 'OTP sent to your Gmail!');
                    const otpEl = document.getElementById('modalForgotOtp');
                    if (otpEl) otpEl.focus();
                })
                .catch(function () {
                    showAuthAlert('error', 'Network error while sending OTP.');
                });
        };

        if (forgotSendForm) {
            forgotSendForm.addEventListener('submit', function (e) {
                e.preventDefault();
                sendForgotOtp(forgotEmailInput ? forgotEmailInput.value : '');
            });
        }

        if (forgotResendBtn) {
            forgotResendBtn.addEventListener('click', function () {
                if (activeForgotEmail) {
                    sendForgotOtp(activeForgotEmail);
                }
            });
        }

        if (forgotChangeBtn) {
            forgotChangeBtn.addEventListener('click', function () {
                clearAuthAlert();
                if (forgotResetForm) forgotResetForm.classList.add('d-none');
                if (forgotSendForm) forgotSendForm.classList.remove('d-none');
            });
        }

        if (forgotResetForm) {
            forgotResetForm.addEventListener('submit', function (e) {
                e.preventDefault();
                clearAuthAlert();
                postAuthForm(forgotResetForm, 'forgot_reset', { email: activeForgotEmail })
                    .then(function (data) {
                        if (!data || !data.success) {
                            showAuthAlert('error', (data && data.message) || 'Could not reset password.');
                            return;
                        }
                        showAuthAlert('success', data.message || 'Password updated!');
                        window.location.href = data.redirect_to || window.location.href;
                    })
                    .catch(function () {
                        showAuthAlert('error', 'Network error. Please try again.');
                    });
            });
        }

        // Auto-open Auth Modal when redirected with ?auth=login|register|forgot
        try {
            const urlParams = new URLSearchParams(window.location.search);
            const authParam = urlParams.get('auth');
            const nextParam = urlParams.get('next') || '';
            if (authParam && ['login', 'register', 'forgot'].includes(authParam)) {
                window.openOfferDimeAuthModal(authParam, nextParam);
                urlParams.delete('auth');
                urlParams.delete('next');
                const cleaned = window.location.pathname + (urlParams.toString() ? ('?' + urlParams.toString()) : '') + window.location.hash;
                window.history.replaceState({}, '', cleaned);
            }
        } catch (err) {
            // Ignore URL parsing issues
        }
    }

    // 17. Community Working / Not Working Deal Feedback
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-deal-feedback]');
        if (!btn) return;
        const wrap = btn.closest('[data-feedback-wrap]');
        const fbUrl = wrap ? wrap.getAttribute('data-feedback-url') : '';
        const dealId = btn.getAttribute('data-deal-id');
        const status = btn.getAttribute('data-deal-feedback');
        if (!fbUrl || !dealId || !status) return;

        btn.disabled = true;
        const body = new URLSearchParams();
        body.append('deal_id', dealId);
        body.append('status', status);
        body.append('csrf_token', csrfToken);

        fetch(fbUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-CSRF-Token': csrfToken
            },
            body: body.toString()
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (!data || !data.success) {
                    alert((data && data.message) || 'Could not save feedback.');
                    return;
                }
                const wCount = document.querySelector('[data-working-count="' + dealId + '"]');
                const nwCount = document.querySelector('[data-not-working-count="' + dealId + '"]');
                if (wCount) wCount.textContent = String(data.working_count || 0);
                if (nwCount) nwCount.textContent = String(data.not_working_count || 0);

                const wBtn = wrap.querySelector('[data-deal-feedback="working"]');
                const nwBtn = wrap.querySelector('[data-deal-feedback="not_working"]');
                if (wBtn) {
                    const active = data.user_feedback === 'working';
                    wBtn.classList.toggle('btn-success', active);
                    wBtn.classList.toggle('btn-outline-success', !active);
                }
                if (nwBtn) {
                    const active = data.user_feedback === 'not_working';
                    nwBtn.classList.toggle('btn-danger', active);
                    nwBtn.classList.toggle('btn-outline-danger', !active);
                }
                if (data.auto_expired) {
                    setTimeout(function () { window.location.reload(); }, 900);
                }
            })
            .catch(function () {
                alert('Network error. Please try again.');
            })
            .finally(function () {
                btn.disabled = false;
            });
    });

    // 18. Telegram Channel Join Popup Modal (Auto-shows on open with 24h dismiss memory & responsive Close buttons)
    const tgJoinEl = document.getElementById('telegramJoinModal');
    if (tgJoinEl && window.bootstrap && window.bootstrap.Modal) {
        const tgDismissKey = 'offerdime_tg_popup_dismissed_at';
        const tgDismissTtlMs = 24 * 60 * 60 * 1000;
        const markTgDismissed = function () {
            try {
                window.localStorage.setItem(tgDismissKey, String(Date.now()));
            } catch (err) {}
        };

        tgJoinEl.addEventListener('hidden.bs.modal', markTgDismissed);
        tgJoinEl.querySelectorAll('[data-tg-popup-close], [data-tg-popup-join]').forEach(function (el) {
            el.addEventListener('click', markTgDismissed);
        });

        const urlParams = new URLSearchParams(window.location.search);
        const forceTgPopup = urlParams.get('tg_popup') === '1';
        const hasAuthParam = urlParams.has('auth');
        let dismissedRecently = false;
        try {
            const lastDismiss = parseInt(window.localStorage.getItem(tgDismissKey) || '0', 10);
            dismissedRecently = lastDismiss > 0 && (Date.now() - lastDismiss) < tgDismissTtlMs;
        } catch (err) {}

        if (forceTgPopup || (!dismissedRecently && !hasAuthParam)) {
            setTimeout(function () {
                const openModal = document.querySelector('.modal.show');
                if (openModal) return;
                window.bootstrap.Modal.getOrCreateInstance(tgJoinEl).show();
            }, forceTgPopup ? 150 : 1200);
        }
    }
});
