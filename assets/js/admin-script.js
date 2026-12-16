jQuery(document).ready(function ($) {

  var MAX_POLL_ATTEMPTS = 30;
  var i18n = (window.prodaiim_ajax && window.prodaiim_ajax.i18n) ? window.prodaiim_ajax.i18n : {};

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str || ''));
    return div.innerHTML;
  }

  // =========================================================================
  // 1. Single Image Upscale with Concurrency Queue (Max 2 at a time)
  // =========================================================================

  var piuSingleQueue = [];
  var piuActiveSingleUpscales = 0;
  var PIU_MAX_CONCURRENT = 2;

  function enqueueSingleUpscale($wrapper, callback) {
    var $btn = $wrapper.find('.piu-upscale-btn');
    if ($btn.hasClass('disabled')) {
      return;
    }

    if (piuActiveSingleUpscales >= PIU_MAX_CONCURRENT) {
      $btn.addClass('disabled').find('span').text(i18n.queued || 'Queued...');
      var $feedback = $wrapper.find('.piu-feedback');
      $feedback.html(
        '<div class="piu-status-pill piu-status-queued" style="background:#f7f6f3;color:#5c5b57;border:1px solid #e6e4df;padding:3px 8px;border-radius:999px;font-size:11px;display:inline-flex;align-items:center;gap:4px;">' +
        '<span>' + escapeHtml(i18n.waiting_queue || 'Queued (waiting)...') + '</span></div>'
      );
    }

    piuSingleQueue.push({
      wrapper: $wrapper,
      callback: callback
    });

    processSingleQueue();
  }

  function processSingleQueue() {
    if (piuActiveSingleUpscales >= PIU_MAX_CONCURRENT || piuSingleQueue.length === 0) {
      return;
    }

    var next = piuSingleQueue.shift();
    piuActiveSingleUpscales++;

    runSingleUpscale(next.wrapper, function (success, resData) {
      piuActiveSingleUpscales--;
      if (typeof next.callback === 'function') {
        next.callback(success, resData);
      }
      processSingleQueue();
    });
  }

  $(document).on('click', '.piu-upscale-btn', function (e) {
    e.preventDefault();

    var $btn = $(this);
    if ($btn.hasClass('disabled')) {
      return;
    }

    var $wrapper = $btn.closest('.piu-action-wrapper');
    enqueueSingleUpscale($wrapper, null);
  });
  
  // =========================================================================
  // Catalog Audit Direct Upscale & Selection Handlers
  // =========================================================================

  function updateAuditSelectedCount(customCount) {
    var $all = $('.piu-audit-product-cb');
    var $checked = $('.piu-audit-product-cb:checked');
    var total = $all.length;
    var count = typeof customCount === 'number' ? customCount : $checked.length;

    var allChecked = total > 0 && $checked.length === total;
    $('#piu-audit-select-all').prop('checked', allChecked)
      .attr('title', allChecked ? 'Deselect All Images' : 'Select All Images');

    var $btn = $('#piu-audit-upscale-selected-btn');
    if (total > 0) {
      $btn.removeClass('piu-hidden').show().css('display', 'inline-flex');
      if (count > 0) {
        $btn.prop('disabled', false).removeAttr('disabled').removeClass('disabled');
        var label = 'Batch Queue (' + count + ')';
        $('#piu-audit-upscale-btn-text').text(label);
        $btn.attr('title', 'Queue ' + count + ' image' + (count === 1 ? '' : 's') + ' for AI upscaling');
      } else {
        $btn.prop('disabled', true).attr('disabled', 'disabled').addClass('disabled');
        $('#piu-audit-upscale-btn-text').text('Batch Queue (0)');
        $btn.attr('title', 'Select one or more images below to queue for upscaling');
      }
      $('#piu-audit-counter').text($checked.length + ' of ' + total + ' selected');
    } else {
      $btn.addClass('piu-hidden').hide();
      $('#piu-audit-counter').empty();
    }
  }

  // Ensure button visibility state is correct on page load
  updateAuditSelectedCount();

  $(document).on('change', '#piu-audit-select-all', function () {
    $('.piu-audit-product-cb').prop('checked', $(this).is(':checked'));
    updateAuditSelectedCount();
  });

  $(document).on('change', '.piu-audit-product-cb', function () {
    updateAuditSelectedCount();
  });

  $(document).on('click', '#piu-audit-upscale-selected-btn', function (e) {
    e.preventDefault();
    var selectedProductIds = [];
    var selectedImageIds = [];
    var allAuditProductIds = [];

    $('.piu-audit-product-cb').each(function () {
      var pId = parseInt($(this).val(), 10);
      if (pId > 0 && allAuditProductIds.indexOf(pId) === -1) {
        allAuditProductIds.push(pId);
      }
    });

    $('.piu-audit-product-cb:checked').each(function () {
      var prodId = parseInt($(this).val(), 10);
      var imgId = parseInt($(this).data('image-id'), 10);

      if (prodId > 0 && selectedProductIds.indexOf(prodId) === -1) {
        selectedProductIds.push(prodId);
      }
      if (imgId > 0 && selectedImageIds.indexOf(imgId) === -1) {
        selectedImageIds.push(imgId);
      }
    });

    if (!selectedImageIds.length) {
      alert(i18n.select_at_least_product || 'Please select at least one image to upscale.');
      return;
    }

    openBulkModal(selectedProductIds.length ? selectedProductIds : allAuditProductIds, {
      onlyLowRes: true,
      selectedImageIds: selectedImageIds
    });
  });

  $(document).on('click', '.piu-audit-quick-upscale-btn', function (e) {
    e.preventDefault();
    var prodId = parseInt($(this).data('product-id'), 10);
    var imgId = parseInt($(this).data('image-id'), 10);
    if (!prodId || !imgId) return;

    openBulkModal([prodId], {
      onlyLowRes: false,
      selectedImageIds: [imgId]
    });
  });

  $(document).on('click', '.piu-bm-rescan-btn', function (e) {
    e.preventDefault();
    $('#piu-bulk-modal-backdrop').fadeOut(150);
    $('#piu-run-audit-btn').trigger('click');
  });

  function runSingleUpscale($wrapper, callback) {
    var $btn = $wrapper.find('.piu-upscale-btn');
    var postId = $wrapper.data('id');
    var productId = $wrapper.data('product-id') || 0;

    // Determine scale and texture (per card or global fallback)
    var scale = $wrapper.find('.piu-scale').val();
    if (!scale && $('.piu-global-scale').length) {
      scale = $('.piu-global-scale').val();
    }
    scale = scale || 2;

    var texture = $wrapper.find('.piu-texture').val();
    if (!texture && $('.piu-global-texture').length) {
      texture = $('.piu-global-texture').val();
    }
    texture = texture || '';

    // Determine replacement mode:
    // In product edit screen: default to safe duplication if safe-mode is checked
    var replace = true;
    if ($wrapper.closest('.piu-product-metabox-wrap').length) {
      var isSafeMode = $('.piu-global-safe-mode').length ? $('.piu-global-safe-mode').is(':checked') : true;
      replace = !isSafeMode;
    }

    // Set as Primary flag
    var setAsPrimary = false;
    var $card = $wrapper.closest('.piu-image-card');
    if ($card.length && $card.attr('data-role') === 'primary') {
      setAsPrimary = true;
    } else {
      var $primaryCheck = $wrapper.find('.piu-set-primary-checkbox');
      if ($primaryCheck.length) {
        setAsPrimary = $primaryCheck.is(':checked');
      }
    }

    var $feedback = $wrapper.find('.piu-feedback');

    $btn.addClass('disabled').find('span').text(i18n.requesting || 'Requesting...');
    $feedback.html(
      '<div class="piu-status-pill piu-status-processing"><svg class="piu-icon-sm piu-animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity="0.25"></circle><path fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg><span>' + escapeHtml(i18n.processing || 'Processing...') + '</span></div>' +
      '<div class="piu-feedback-eta">' + escapeHtml(i18n.eta || 'ETA: ~5s') + '</div>'
    );

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_upscale_image',
        nonce: window.prodaiim_ajax.nonce,
        post_id: postId,
        product_id: productId,
        texture: texture,
        scale: scale,
        replace: replace,
        set_as_primary: setAsPrimary,
      },
      success: function (response) {
        if (response.success) {
          if (response.data.status === 'succeeded' && response.data.url) {
            markAsDone($wrapper, response.data);
            if (typeof callback === 'function') callback(true, response.data);
          } else if (response.data.status === 'processing' && response.data.id) {
            pollStatus(response.data.id, postId, productId, texture, scale, replace, setAsPrimary, $wrapper, 0, callback);
          } else {
            $feedback.html('<span class="piu-text-warn">' + escapeHtml(i18n.refresh || 'Processing started... please refresh later.') + '</span>');
            $btn.removeClass('disabled').find('span').text(i18n.upscale || 'Upscale');
            if (typeof callback === 'function') callback(false);
          }
        } else {
          if (response.data && response.data.code === 'no_credits') {
            showCreditLimitModal(response.data.message);
          }
          var rawMsg = response.data && response.data.message ? response.data.message : 'Error';
          if (rawMsg.toLowerCase().indexOf('content moderation') !== -1 || rawMsg.indexOf('MODERATION') !== -1) {
            rawMsg = i18n.verification_timeout || 'Verification timed out. Please click Try Again in a moment.';
          }
          $feedback.html('<span class="piu-text-danger">' + escapeHtml(rawMsg) + '</span>');
          $btn.removeClass('disabled').find('span').text(i18n.try_again || 'Try Again');
          if (typeof callback === 'function') callback(false, response.data);
        }
      },
      error: function () {
        $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.req_failed || 'Request failed') + '</span>');
        $btn.removeClass('disabled').find('span').text(i18n.try_again || 'Try Again');
        if (typeof callback === 'function') callback(false, { message: i18n.req_failed || 'Request failed' });
      },
    });
  }

  function pollStatus(imageId, postId, productId, texture, scale, replace, setAsPrimary, $wrapper, attempt, callback) {
    var $feedback = $wrapper.find('.piu-feedback');
    var $btn = $wrapper.find('.piu-upscale-btn');

    if (attempt >= MAX_POLL_ATTEMPTS) {
      $feedback.html('<span class="piu-text-warn">' + escapeHtml(i18n.timeout || 'Still processing. Please refresh the page later.') + '</span>');
      $btn.removeClass('disabled').find('span').text(i18n.upscale || 'Upscale');
      if (typeof callback === 'function') callback(false);
      return;
    }

    setTimeout(function () {
      $.ajax({
        url: window.prodaiim_ajax.ajax_url,
        type: 'POST',
        data: {
          action: 'prodaiim_check_status',
          nonce: window.prodaiim_ajax.nonce,
          image_id: imageId,
          post_id: postId,
          product_id: productId,
          scale: scale,
          replace: replace,
          set_as_primary: setAsPrimary,
        },
        success: function (response) {
          if (response.success) {
            if (response.data.status === 'succeeded') {
              markAsDone($wrapper, response.data);
              if (typeof callback === 'function') callback(true, response.data);
            } else if (response.data.status === 'processing') {
              pollStatus(imageId, postId, productId, texture, scale, replace, setAsPrimary, $wrapper, attempt + 1, callback);
            } else {
              $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.failed || 'Upscale Failed') + '</span>');
              $btn.removeClass('disabled').find('span').text(i18n.try_again || 'Try Again');
              if (typeof callback === 'function') callback(false);
            }
          } else {
            var rawMsg = response.data && response.data.message ? response.data.message : 'Error';
          if (rawMsg.toLowerCase().indexOf('content moderation') !== -1 || rawMsg.indexOf('MODERATION') !== -1) {
            rawMsg = i18n.verification_timeout || 'Verification timed out. Please click Try Again in a moment.';
          }
          $feedback.html('<span class="piu-text-danger">' + escapeHtml(rawMsg) + '</span>');
            $btn.removeClass('disabled').find('span').text(i18n.try_again || 'Try Again');
            if (typeof callback === 'function') callback(false, response.data);
          }
        },
        error: function () {
          $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.check_fail || 'Status check failed') + '</span>');
          $btn.removeClass('disabled').find('span').text(i18n.try_again || 'Try Again');
          if (typeof callback === 'function') callback(false, { message: i18n.check_fail || 'Status check failed' });
        },
      });
    }, 3000);
  }

  function markAsDone($wrapper, data) {
    var $card = $wrapper.closest('.piu-image-card');
    var isInProductMetaBox = $wrapper.closest('.piu-product-metabox-wrap').length > 0 || $card.length > 0;

    if (!isInProductMetaBox) {
      // Media Library list column or single attachment edit:
      // Show Upscaled pill and 1-click Restore Original button when backup exists.
      var mediaAttachId = (data && data.target_id) ? data.target_id : $wrapper.data('id');
      var upscaledPillHtml =
        '<div class="piu-action-wrapper" data-id="' + escapeHtml(String(mediaAttachId || '')) + '">' +
        '<div class="piu-status-pill piu-status-done">' +
          '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>' +
          '</svg>' +
          '<span>' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span>' +
        '</div>';
      if (data && data.has_backup) {
        upscaledPillHtml +=
          '<div class="piu-restore-row" style="margin-top:6px;">' +
            '<button type="button" class="button button-small piu-restore-btn">' + escapeHtml(i18n.restore_original || 'Restore Original') + '</button>' +
          '</div>';
      }
      if (data && data.webp_protected && data.warning_message) {
        var cleanupUrl = (window.prodaiim_ajax && window.prodaiim_ajax.cleanup_url) ? window.prodaiim_ajax.cleanup_url : '';
        upscaledPillHtml +=
          '<div class="piu-webp-protected-note">' +
            '<span>' + escapeHtml(data.warning_message) + '</span>' +
            (cleanupUrl ? ' <a href="' + escapeHtml(cleanupUrl) + '">' + escapeHtml(i18n.review_cleanup || 'Review in Old Image Cleanup') + ' &rarr;</a>' : '') +
          '</div>';
      }
      upscaledPillHtml += '<div class="piu-feedback"></div></div>';
      $wrapper.replaceWith(upscaledPillHtml);
      return;
    }

    // Product meta box card: show upscaled badge permanently on the card
    $wrapper.find('.piu-upscale-btn span').text(i18n.upscaled || 'Upscaled!');
    $wrapper.find('.piu-upscale-btn').removeClass('piu-btn-primary').addClass('piu-btn-secondary');
    if (data && data.has_backup && !$wrapper.find('.piu-restore-btn').length) {
      $wrapper.find('.piu-feedback').before(
        '<div class="piu-restore-row" style="margin-top:6px;">' +
          '<button type="button" class="button button-small piu-restore-btn" style="width:100%; justify-content:center; font-size:11px;">' +
            escapeHtml(i18n.restore_original || 'Restore Original') +
          '</button>' +
        '</div>'
      );
    }
    if (data && data.webp_protected && data.warning_message) {
      var cardCleanupUrl = (window.prodaiim_ajax && window.prodaiim_ajax.cleanup_url) ? window.prodaiim_ajax.cleanup_url : '';
      $wrapper.find('.piu-feedback').html(
        '<div class="piu-webp-protected-note">' +
          '<span>' + escapeHtml(data.warning_message) + '</span>' +
          (cardCleanupUrl ? ' <a href="' + escapeHtml(cardCleanupUrl) + '" target="_blank" rel="noopener">' + escapeHtml(i18n.review_cleanup || 'Review in Old Image Cleanup') + ' &rarr;</a>' : '') +
        '</div>'
      );
      setTimeout(function() {
        $wrapper.find('.piu-upscale-btn span').text(i18n.upscale || 'Upscale');
        $wrapper.find('.piu-upscale-btn').removeClass('piu-btn-secondary').addClass('piu-btn-primary');
      }, 3000);
    } else {
      $wrapper.find('.piu-feedback').html('<span style="color:#10b981; font-size:12px;">' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span>');
      setTimeout(function() {
        $wrapper.find('.piu-upscale-btn span').text(i18n.upscale || 'Upscale');
        $wrapper.find('.piu-upscale-btn').removeClass('piu-btn-secondary').addClass('piu-btn-primary');
        $wrapper.find('.piu-feedback').empty();
      }, 3000);
    }

    if (!data) return;

    var newSrc = data.thumb_src || data.src || data.url;
    var fullSrc = data.src || data.url;

    // Check if inside Product Meta Box card
    var $card = $wrapper.closest('.piu-image-card');
    if ($card.length) {
      // Update card target ID and checkbox value so subsequent operations use the new attachment ID
      if (data.target_id) {
        $card.attr('data-id', data.target_id);
        $card.find('.piu-card-checkbox').val(data.target_id);
        $wrapper.attr('data-id', data.target_id);
      }

      // Update preview thumbnail image
      if (newSrc) {
        $card.find('.piu-preview-img').attr('src', newSrc).removeAttr('srcset');
      }
      // Update full size link
      if (fullSrc) {
        $card.find('.piu-preview-link').attr('href', fullSrc);
      }
      // Update dimensions
      if (data.width && data.height) {
        $card.find('.piu-dim-val').text(data.width + ' × ' + data.height + ' px');
        if (data.width >= 1000 && data.height >= 1000) {
          $card.find('.piu-status-warn').remove();
        }
      }
      // Update file size
      if (data.filesize) {
        $card.find('.piu-size-val').text(data.filesize);
      }
      // Ensure "Upscaled" badge in card header
      if (!$card.find('.piu-card-badges .piu-status-done').length) {
        $card.find('.piu-card-badges').prepend(
          '<span class="piu-status-pill piu-status-done"><svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><span>' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span></span>'
        );
      }

      // If set as primary, visually update card and WooCommerce native featured image box
      if (data.is_primary) {
        $('.piu-image-card').removeClass('piu-card-primary');
        $('.piu-image-card .piu-card-overlay-bottom-left').remove();
        $('.piu-image-card .piu-set-primary-compact').show();
        $('.piu-image-card .piu-set-primary-checkbox').prop('checked', false);

        $card.addClass('piu-card-primary');
        $card.find('.piu-card-preview-area').append('<div class="piu-card-overlay-bottom-left"><span class="piu-badge piu-badge-primary">' + escapeHtml(i18n.primary_updated || i18n.primary || 'Main Image') + '</span></div>');
        $card.find('.piu-set-primary-compact').hide();
        $card.find('.piu-set-primary-checkbox').prop('checked', true);

        // Update native WooCommerce Featured Image box preview if on screen
        if ($('#set-post-thumbnail img').length && newSrc) {
          $('#set-post-thumbnail img').attr('src', newSrc).removeAttr('srcset');
        }
        if ($('#_thumbnail_id').length && data.target_id) {
          $('#_thumbnail_id').val(data.target_id);
        }
      }

      // Sync WooCommerce native product gallery input & DOM preview
      if (data.gallery_updated && data.new_gallery_ids !== undefined) {
        $('#product_image_gallery').val(data.new_gallery_ids);
        if (data.original_post_id && data.target_id) {
          var $galleryItem = $('#product_images_container').find('li.image[data-attachment_id="' + data.original_post_id + '"]');
          if ($galleryItem.length) {
            $galleryItem.attr('data-attachment_id', data.target_id);
            if (newSrc) {
              $galleryItem.find('img').attr('src', newSrc).removeAttr('srcset');
            }
          }
        }
      }

      // Sync WooCommerce native variations panel if variation thumbnails updated
      if (data.updated_variations && data.updated_variations.length && data.original_post_id && data.target_id) {
        $('input.upload_image_id[value="' + data.original_post_id + '"]').each(function() {
          $(this).val(data.target_id);
          var $container = $(this).closest('.upload_image_button, .upload_image');
          if ($container.length && newSrc) {
            $container.find('img').attr('src', newSrc).removeAttr('srcset');
          }
        });
      }
    }

    // Update Media Library edit attachment previews if applicable
    if (fullSrc) {
      $('.wp_attachment_image img, #thumbnail-head-content img, .attachment-media-view img').each(function () {
        $(this).attr('src', fullSrc);
        $(this).removeAttr('srcset');
      });
    }

    if (data.width && data.height) {
      $('.misc-pub-dimensions strong, .attachment-info .dimensions').each(function () {
        $(this).text(data.width + ' by ' + data.height + ' pixels');
      });
      $('.attachment-info .file-size').each(function () {
        if (data.filesize) {
          $(this).html('<strong>File size:</strong> ' + escapeHtml(data.filesize));
        }
      });
    }
  }

  // =========================================================================
  // 2. Batch Selection & Bulk Upscale in Product Meta Box
  // =========================================================================

  function updateSelectedCount() {
    var totalCards = $('.piu-card-checkbox').length;
    var checkedCount = $('.piu-card-checkbox:checked').length;

    $('.piu-selected-count').text(checkedCount);

    if (checkedCount > 0) {
      $('.piu-bulk-upscale-btn').removeAttr('disabled').removeClass('disabled');
    } else {
      $('.piu-bulk-upscale-btn').attr('disabled', 'disabled').addClass('disabled');
    }

    // Update select-all checkbox state
    var $selectAll = $('.piu-select-all-checkbox');
    if (totalCards > 0 && checkedCount === totalCards) {
      $selectAll.prop('checked', true).prop('indeterminate', false);
    } else if (checkedCount > 0 && checkedCount < totalCards) {
      $selectAll.prop('checked', false).prop('indeterminate', true);
    } else {
      $selectAll.prop('checked', false).prop('indeterminate', false);
    }
  }

  // Individual card selection toggle
  $(document).on('change', '.piu-card-checkbox', function () {
    var $checkbox = $(this);
    var $card = $checkbox.closest('.piu-image-card');

    if ($checkbox.is(':checked')) {
      $card.addClass('piu-card-selected');
    } else {
      $card.removeClass('piu-card-selected');
    }

    updateSelectedCount();
  });

  // Ensure only one "Set as Main Product Image" is checked at a time in a grid
  $(document).on('change', '.piu-set-primary-checkbox', function () {
    if ($(this).is(':checked')) {
      $(this).closest('.piu-image-grid').find('.piu-set-primary-checkbox').not(this).prop('checked', false);
    }
  });

  // Select all checkbox toggle
  $(document).on('change', '.piu-select-all-checkbox', function () {
    var isChecked = $(this).is(':checked');

    $('.piu-card-checkbox').prop('checked', isChecked).each(function () {
      var $card = $(this).closest('.piu-image-card');
      if (isChecked) {
        $card.addClass('piu-card-selected');
      } else {
        $card.removeClass('piu-card-selected');
      }
    });

    updateSelectedCount();
  });

  // Bulk upscale execution
  $(document).on('click', '.piu-bulk-upscale-btn', function (e) {
    e.preventDefault();

    var $checked = $('.piu-card-checkbox:checked');
    if (!$checked.length) {
      alert(i18n.select_at_least || 'Please select at least one image to upscale.');
      return;
    }

    var $btn = $(this);
    $btn.attr('disabled', 'disabled').addClass('disabled');
    $('.piu-upscale-btn').attr('disabled', 'disabled').addClass('disabled');

    var $progressWrap = $('.piu-bulk-progress-wrap');
    var $progressFill = $('.piu-bulk-progress-fill');
    var $progressText = $('.piu-bulk-progress-text');

    $progressWrap.slideDown(200);
    $progressFill.css('width', '5%');
    $progressText.text(i18n.processing || 'Processing...');

    var queue = [];
    $checked.each(function () {
      var $card = $(this).closest('.piu-image-card');
      var $wrapper = $card.find('.piu-action-wrapper');
      if ($wrapper.length) {
        queue.push($wrapper);
      }
    });

    var total = queue.length;
    var currentIndex = 0;
    var successCount = 0;
    var isAborted = false;

    function processNext() {
      if (isAborted) return;

      if (currentIndex >= total) {
        // Complete
        $progressFill.css('width', '100%');
        $progressText.html('<strong>' + escapeHtml(i18n.batch_completed || 'Batch upscale completed!') + '</strong> (' + successCount + '/' + total + ' succeeded)');
        $btn.removeAttr('disabled').removeClass('disabled');
        $('.piu-upscale-btn').removeAttr('disabled').removeClass('disabled');
        $('.piu-card-checkbox').prop('checked', false);
        $('.piu-image-card').removeClass('piu-card-selected');
        updateSelectedCount();

        setTimeout(function () {
          $progressWrap.slideUp(400);
        }, 6000);
        return;
      }

      var $currentWrapper = queue[currentIndex];
      var progressPercent = Math.min(100, Math.round(((currentIndex + 1) / total) * 100));
      $progressFill.css('width', Math.max(progressPercent, 10) + '%');
      $progressText.text(i18n.processing + ' ' + (currentIndex + 1) + '/' + total);

      runSingleUpscale($currentWrapper, function (success, resData) {
        if (isAborted) return;

        var errMsg = resData && resData.message ? resData.message : '';
        var isCreditLimit = (resData && resData.code === 'no_credits') || (errMsg && errMsg.toLowerCase().indexOf('credit') !== -1);
        var isBlocked = (resData && resData.code === 'account_blocked') || (errMsg && errMsg.toLowerCase().indexOf('blocked') !== -1);

        if (isCreditLimit || isBlocked) {
          isAborted = true;
          $progressFill.css({ 'width': '100%', 'background': '#ef4444' });
          $progressText.html('<strong class="piu-text-danger">' + escapeHtml(errMsg || (i18n.operation_stopped || 'Operation stopped: Credit limit reached.')) + '</strong>');
          $btn.removeAttr('disabled').removeClass('disabled');
          $('.piu-upscale-btn').removeAttr('disabled').removeClass('disabled');
          return;
        }

        if (success) successCount++;
        currentIndex++;
        processNext();
      });
    }

    processNext();
  });

  // =========================================================================
  // 3. Global Bulk Action on WooCommerce Products List (edit.php?post_type=product)
  // =========================================================================

  var scannedData = null;
  var isBulkProcessing = false;
  var modalSelectedImageIds = {};
  var bulkSuccessImageIds = [];
  var currentBulkQueue = [];
  var currentBulkFailedItems = [];
  var currentBulkOptions = {};

  // Intercept Bulk Action submit on Media Library and Products screen
  $(document).on('click', '#doaction, #doaction2', function (e) {
    var $btn = $(this);
    var isTop = $btn.attr('id') === 'doaction';
    var actionVal = isTop ? $('select[name="action"]').val() : $('select[name="action2"]').val();

    // 1. Media Library Bulk Upscale (upload.php)
    if (actionVal === 'prodaiim_batch_upscale') {
      e.preventDefault();

      var mediaIds = [];
      $('tbody th.check-column input[type="checkbox"]:checked, #the-list input[name="media[]"]:checked, input[name="media[]"]:checked').each(function () {
        var val = $(this).val();
        if (val && !isNaN(val)) {
          var id = parseInt(val, 10);
          if (id > 0 && mediaIds.indexOf(id) === -1) {
            mediaIds.push(id);
          }
        }
      });

      if (!mediaIds.length) {
        alert(i18n.select_at_least || 'Please select at least one image to upscale.');
        return;
      }

      openMediaBatchModal(mediaIds);
      return;
    }

    // 2. WooCommerce Products Bulk Upscale (edit.php?post_type=product)
    if (actionVal !== 'prodaiim_bulk_upscale_products') {
      return; // Not our action, allow normal WordPress form handling
    }

    e.preventDefault();

    // Collect checked product IDs
    var productIds = [];
    $('tbody th.check-column input[type="checkbox"]:checked, #the-list input[name="post[]"]:checked').each(function () {
      var val = $(this).val();
      if (val && !isNaN(val)) {
        productIds.push(parseInt(val, 10));
      }
    });

    if (!productIds.length) {
      alert(i18n.select_at_least_product || 'Please select at least one product to upscale images.');
      return;
    }

    openBulkModal(productIds);
  });

  function openMediaBatchModal(mediaIds) {
    var $backdrop = getOrCreateModal();
    isBulkProcessing = false;

    var count = mediaIds.length;
    var subTitle = count + ' ' + (count === 1 ? 'image selected from Media Library' : 'images selected from Media Library');

    $backdrop.find('.piu-bm-title').text(i18n.media_batch_title || 'Media Library AI Upscaler');
    $backdrop.find('.piu-bm-subtitle').text(subTitle);
    $backdrop.find('.piu-bm-loading').hide();

    var defaultSafe = (window.prodaiim_ajax && window.prodaiim_ajax.default_safe_mode) ? true : false;
    var defaultScale = (window.prodaiim_ajax && window.prodaiim_ajax.default_scale) ? parseInt(window.prodaiim_ajax.default_scale, 10) : 2;

    var items = [];
    mediaIds.forEach(function (id) {
      var $row = $('#post-' + id);
      var thumb = $row.find('img').first().attr('src') || '';
      var title = $row.find('.column-title strong a, .column-title strong, .filename').first().text().trim() || ('Attachment #' + id);
      items.push({
        id: id,
        thumbSrc: thumb,
        title: title
      });
    });

    var html =
      '<div class="piu-bm-controls-panel">' +
        '<div class="piu-bm-controls-row">' +
          '<div class="piu-bm-field">' +
            '<label class="piu-control-label">' + escapeHtml(i18n.upscale_factor_label || 'Upscale Factor:') + '</label>' +
            '<select id="piu-media-scale" class="piu-select">' +
              '<option value="2"' + (defaultScale === 2 ? ' selected' : '') + '>' + escapeHtml(i18n.scale_2x || '2x - Fast (Double Resolution)') + '</option>' +
              '<option value="4"' + (defaultScale === 4 ? ' selected' : '') + '>' + escapeHtml(i18n.scale_4x || '4x - High Detail (Quadruple)') + '</option>' +
              '<option value="8"' + (defaultScale === 8 ? ' selected' : '') + '>' + escapeHtml(i18n.scale_8x || '8x - Ultra HD (Max Quality)') + '</option>' +
            '</select>' +
          '</div>' +
          '<div class="piu-bm-field">' +
            '<label class="piu-control-label">' + escapeHtml(i18n.texture_preset_label || 'Preset Mode:') + '</label>' +
            '<select id="piu-media-texture" class="piu-select">' +
              '<option value="" selected>' + escapeHtml(i18n.texture_none || 'Standard Product') + '</option>' +
              '<option value="Model">' + escapeHtml(i18n.texture_model || 'Model / Portrait') + '</option>' +
            '</select>' +
          '</div>' +
        '</div>' +
        '<div class="piu-bm-options-grid">' +
          '<label class="piu-checkbox-label" title="' + escapeHtml(i18n.safe_mode_title || 'Creates a new media attachment file instead of permanently overwriting') + '">' +
            '<input type="checkbox" id="piu-media-safe-mode" ' + (defaultSafe ? 'checked' : '') + '>' +
            '<strong>' + escapeHtml(i18n.safe_duplication || 'Safe Duplication:') + '</strong> ' + escapeHtml(i18n.safe_mode_desc || 'Preserve original files') +
          '</label>' +
        '</div>' +
      '</div>' +
      '<div class="piu-bm-preview-toolbar" style="margin-top: 14px;">' +
        '<span class="piu-bm-toolbar-title">' + count + ' ' + (count === 1 ? 'Image to Upscale' : 'Images to Upscale') + '</span>' +
      '</div>' +
      '<div class="piu-media-preview-list">';

    items.forEach(function (it) {
      html +=
        '<div class="piu-media-chip" data-id="' + it.id + '">' +
          (it.thumbSrc ? '<img src="' + escapeHtml(it.thumbSrc) + '" style="width: 24px; height: 24px; object-fit: cover; border-radius: 4px; border: 1px solid #27272b;" alt="">' : '') +
          '<span>' + escapeHtml(it.title) + '</span>' +
          '<span class="piu-media-chip-status" style="margin-left: 4px;"></span>' +
        '</div>';
    });

    html +=
      '</div>' +
      '<div class="piu-bm-progress-wrap piu-media-progress-wrap" style="display:none; margin-top: 16px;">' +
        '<div class="piu-bm-progress-header" style="display: flex; justify-content: space-between; font-size: 12px; font-weight: 600; margin-bottom: 6px;">' +
          '<span class="piu-media-progress-text">Preparing batch...</span>' +
          '<span class="piu-media-progress-pct">0%</span>' +
        '</div>' +
        '<div class="piu-bm-progress-bar" style="background: #27272b; height: 8px; border-radius: 999px; overflow: hidden;">' +
          '<div class="piu-bulk-progress-fill piu-media-progress-fill" style="width:0%; height: 100%; background: #2563eb; transition: width 0.2s ease;"></div>' +
        '</div>' +
        '<div class="piu-media-active-item" style="margin-top: 10px; font-size: 12px; color: #a1a1aa;"></div>' +
        '<div id="piu-media-failed-box" style="display:none; margin-top:12px;"></div>' +
      '</div>';

    var footerHtml =
      '<div class="piu-bm-footer-left">' +
        '<button type="button" class="piu-btn-secondary piu-bm-close-btn">' + escapeHtml(i18n.cancel || 'Cancel') + '</button>' +
      '</div>' +
      '<div class="piu-bm-footer-right">' +
        '<button type="button" class="piu-btn-primary piu-media-start-btn" style="display: inline-flex; align-items: center; gap: 6px;">' +
          '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>' +
          '<span>' + escapeHtml(i18n.start_batch_upscale || 'Start Batch Upscale') + '</span>' +
        '</button>' +
      '</div>';

    $backdrop.find('.piu-bm-content').show().html(html);
    $backdrop.find('.piu-bm-footer').show().html(footerHtml);
    $backdrop.fadeIn(200);

    window.prodaiim_media_batch_items = items;
  }

  // Start Media Library Batch Upscale
  $(document).on('click', '.piu-media-start-btn', function (e) {
    e.preventDefault();
    var items = window.prodaiim_media_batch_items || [];
    if (!items.length) return;

    var scale = parseInt($('#piu-media-scale').val(), 10) || 2;
    var texture = $('#piu-media-texture').val() || '';
    var safeMode = $('#piu-media-safe-mode').is(':checked');

    isBulkProcessing = true;

    // Lock controls
    $('#piu-media-scale, #piu-media-texture, #piu-media-safe-mode').attr('disabled', 'disabled');
    $('.piu-media-start-btn').attr('disabled', 'disabled').addClass('disabled');

    var $progressWrap = $('.piu-media-progress-wrap');
    var $progressFill = $('.piu-media-progress-fill');
    var $progressText = $('.piu-media-progress-text');
    var $progressPct  = $('.piu-media-progress-pct');
    var $activeItem   = $('.piu-media-active-item');

    $progressWrap.slideDown(200);

    var total = items.length;
    var currentIndex = 0;
    var successCount = 0;
    var failedCount = 0;
    var webpProtectedCount = 0;
    var mediaFailedItems = [];

    function processNextMedia() {
      if (!isBulkProcessing) return;

      if (currentIndex >= total) {
        isBulkProcessing = false;
        $progressFill.css('width', '100%');
        $progressPct.text('100%');
        var summaryHtml = '<strong>' + escapeHtml(i18n.batch_completed || 'Batch upscale completed!') + '</strong> (' + successCount + ' succeeded, ' + failedCount + ' failed)';
        if (mediaFailedItems.length > 0) {
          summaryHtml += ' <button type="button" class="piu-view-media-failed-toggle" style="background:none; border:none; color:#ef4444; font-weight:700; text-decoration:underline; cursor:pointer; padding:0 4px; font-size:12px;">' + escapeHtml(i18n.view_failed || 'View Failed Details') + '</button>';
        }
        $progressText.html(summaryHtml);
        if (webpProtectedCount > 0) {
          var mediaCleanupUrl = (window.prodaiim_ajax && window.prodaiim_ajax.cleanup_url) ? window.prodaiim_ajax.cleanup_url : '';
          $activeItem.html(
            '<div class="piu-webp-protected-note">' +
              escapeHtml(webpProtectedCount + ' image(s) kept their original URL because hardcoded references were found and created WebP copies instead.') +
              (mediaCleanupUrl ? ' <a href="' + escapeHtml(mediaCleanupUrl) + '" target="_blank" rel="noopener">' + escapeHtml(i18n.review_cleanup || 'Review in Old Image Cleanup') + ' &rarr;</a>' : '') +
            '</div>'
          );
        } else {
          $activeItem.empty();
        }

        if (mediaFailedItems.length > 0) {
          var failHtml =
            '<div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px; padding: 12px; margin-top: 10px;">' +
              '<div style="font-weight:700; color:#fca5a5; font-size:12px; margin-bottom:8px;">' + escapeHtml(i18n.failed_items_title || 'Failed Items Breakdown') + ' (' + mediaFailedItems.length + '):</div>' +
              '<div style="max-height: 150px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px;">';
          mediaFailedItems.forEach(function (f) {
            failHtml +=
              '<div style="display:flex; align-items:center; gap:8px; background:#0b0b0c; border:1px solid #27272b; border-radius:6px; padding:6px 10px; font-size:12px;">' +
                (f.thumbSrc ? '<img src="' + escapeHtml(f.thumbSrc) + '" style="width:24px; height:24px; object-fit:cover; border-radius:4px; border:1px solid #27272b; flex-shrink:0;">' : '') +
                '<span style="flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:600; color:#f5f5f4;">' + escapeHtml(f.title) + '</span>' +
                '<span style="color:#fca5a5; font-size:11px; font-weight:500;">' + escapeHtml(f.error) + '</span>' +
              '</div>';
          });
          failHtml += '</div></div>';
          $('#piu-media-failed-box').html(failHtml).slideDown(200);
        }

        var reloadBtn =
          '<button type="button" class="piu-btn-primary piu-bm-reload-btn" style="display: inline-flex; align-items: center; gap: 6px;">' +
            '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>' +
            '<span>' + escapeHtml(i18n.close_and_reload || 'Close & Reload') + '</span>' +
          '</button>';

        var retryBtn = mediaFailedItems.length > 0
          ? '<button type="button" class="piu-btn-secondary piu-media-retry-failed-btn" style="display: inline-flex; align-items: center; gap: 6px; margin-right: 8px; border-color: #ef4444; color: #ef4444; font-weight:600;">' +
              '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>' +
              '<span>' + escapeHtml(i18n.retry_failed || 'Retry Failed') + ' (' + mediaFailedItems.length + ')</span>' +
            '</button>'
          : '';

        $('.piu-bm-footer-right').html(retryBtn + reloadBtn);
        return;
      }

      var item = items[currentIndex];
      var pct = Math.min(100, Math.round(((currentIndex + 1) / total) * 100));
      $progressFill.css('width', Math.max(pct, 5) + '%');
      $progressPct.text(pct + '%');
      $progressText.text(
        escapeHtml(i18n.upscaling_item || 'Upscaling') + ' ' + (currentIndex + 1) + '/' + total + ': ' + item.title
      );

      var $chip = $('.piu-media-chip[data-id="' + item.id + '"]');
      $chip.css({ 'border-color': '#2563eb', 'background': 'rgba(37, 99, 235, 0.16)' });
      $chip.find('.piu-media-chip-status').html('<span style="color:#60a5fa;">…</span>');

      $activeItem.html(
        '<span>Processing: <strong>' + escapeHtml(item.title) + '</strong> (ETA: ~5s)</span>'
      );

      $.ajax({
        url: window.prodaiim_ajax.ajax_url,
        type: 'POST',
        data: {
          action: 'prodaiim_upscale_image',
          nonce: window.prodaiim_ajax.nonce,
          post_id: item.id,
          product_id: 0,
          texture: texture,
          scale: scale,
          replace: !safeMode,
          set_as_primary: false,
        },
        success: function (res) {
          if (!isBulkProcessing) return;

          if (res.success && res.data && res.data.status === 'succeeded') {
            successCount++;
            if (res.data.webp_protected) {
              webpProtectedCount++;
            }
            $chip.css({ 'border-color': '#10b981', 'background': 'rgba(16, 185, 129, 0.14)' });
            $chip.find('.piu-media-chip-status').html('<span style="color:#34d399; font-weight:700;">✓</span>');
            $chip.attr('title', res.data.warning_message || 'Upscaled successfully');
            currentIndex++;
            processNextMedia();
          } else if (res.success && res.data && res.data.status === 'processing' && res.data.id) {
            pollBulkItemStatus(res.data.id, { id: item.id, productId: 0, role: '' }, { scale: scale, safeMode: safeMode, setPrimary: false }, 0, function (ok, pollData) {
              if (ok) {
                successCount++;
                if (pollData && pollData.webp_protected) {
                  webpProtectedCount++;
                }
                $chip.css({ 'border-color': '#10b981', 'background': 'rgba(16, 185, 129, 0.14)' });
                $chip.find('.piu-media-chip-status').html('<span style="color:#34d399; font-weight:700;">✓</span>');
                $chip.attr('title', (pollData && pollData.warning_message) ? pollData.warning_message : 'Upscaled successfully');
              } else {
                var errDetail = pollData && pollData.message ? pollData.message : (i18n.req_failed || 'Failed');
                failedCount++;
                $chip.css({ 'border-color': '#ef4444', 'background': 'rgba(239, 68, 68, 0.14)' });
                $chip.find('.piu-media-chip-status').html('<span style="color:#f87171; font-weight:700;">✗</span>');
                $chip.attr('title', 'Failed: ' + errDetail);
                mediaFailedItems.push({ id: item.id, title: item.title, thumbSrc: item.thumbSrc, error: errDetail });
              }
              currentIndex++;
              processNextMedia();
            });
          } else {
            var failReason = res.data && res.data.message ? res.data.message : (i18n.req_failed || 'Failed');
            failedCount++;
            $chip.css({ 'border-color': '#ef4444', 'background': 'rgba(239, 68, 68, 0.14)' });
            $chip.find('.piu-media-chip-status').html('<span style="color:#f87171; font-weight:700;">✗</span>');
            $chip.attr('title', 'Failed: ' + failReason);
            mediaFailedItems.push({ id: item.id, title: item.title, thumbSrc: item.thumbSrc, error: failReason });

            if (res.data && res.data.code === 'no_credits') {
              showCreditLimitModal(res.data.message);
              isBulkProcessing = false;
              return;
            }
            currentIndex++;
            processNextMedia();
          }
        },
        error: function () {
          failedCount++;
          var netErr = i18n.req_failed || 'Network error';
          $chip.css({ 'border-color': '#ef4444', 'background': 'rgba(239, 68, 68, 0.14)' });
          $chip.find('.piu-media-chip-status').html('<span style="color:#f87171; font-weight:700;">✗</span>');
          $chip.attr('title', 'Failed: ' + netErr);
          mediaFailedItems.push({ id: item.id, title: item.title, thumbSrc: item.thumbSrc, error: netErr });
          currentIndex++;
          processNextMedia();
        }
      });
    }

    $(document).on('click', '.piu-view-media-failed-toggle', function (e) {
      e.preventDefault();
      $('#piu-media-failed-box').slideToggle(200);
    });

    $(document).on('click', '.piu-media-retry-failed-btn', function (e) {
      e.preventDefault();
      if (isBulkProcessing || !mediaFailedItems.length) return;
      items = mediaFailedItems.slice();
      mediaFailedItems = [];
      total = items.length;
      currentIndex = 0;
      failedCount = 0;
      isBulkProcessing = true;
      $('#piu-media-failed-box').slideUp(150);
      $progressFill.css('width', '5%');
      $progressPct.text('0%');
      $progressText.text(escapeHtml(i18n.retrying_failed || 'Retrying failed items...'));
      processNextMedia();
    });

    processNextMedia();
  });

  function getOrCreateModal() {
    var $modal = $('#piu-bulk-modal-backdrop');
    if ($modal.length) {
      return $modal;
    }

    var html =
      '<div id="piu-bulk-modal-backdrop" class="piu-modal-backdrop" style="display:none;">' +
        '<div id="piu-bulk-modal" class="piu-modal">' +
          '<div class="piu-bm-header">' +
            '<div class="piu-bm-title-group">' +
              '<div class="piu-bm-icon">' +
                '<svg viewBox="0 0 350 350" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><clipPath id="piu-bm-icon-clip"><rect width="350" height="350" rx="60"/></clipPath></defs><g clip-path="url(#piu-bm-icon-clip)"><rect width="350" height="350" rx="60" fill="#ffffff"/><path fill-rule="evenodd" clip-rule="evenodd" d="M349.5 349.5H0V0H349.5V349.5ZM60 260V290H90V260H60ZM120 260V290H150V260H120ZM180 260V290H210V260H180ZM90 230V260H120V230H90ZM150 230V260H180V230H150ZM229 180V240H289V180H229ZM60 200V230H90V200H60ZM120 200V230H150V200H120ZM90 170V200H120V170H90ZM109 65V125H169V180H229V120H169V65H109ZM60 140V170H90V140H60ZM229 60V120H289V60H229Z" fill="#2563EB"/></g></svg>' +
              '</div>' +
              '<div>' +
                '<h2 class="piu-bm-title">' + escapeHtml(i18n.bulk_title || 'Bulk AI Image Upscaler') + '</h2>' +
                '<div class="piu-bm-subtitle"></div>' +
              '</div>' +
            '</div>' +
            '<button type="button" class="piu-bm-close" title="' + escapeHtml(i18n.close || 'Close') + '">&times;</button>' +
          '</div>' +
          '<div class="piu-bm-body">' +
            '<div class="piu-bm-loading">' +
              '<svg class="piu-icon-lg piu-animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity="0.25"></circle><path fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>' +
              '<span>' + escapeHtml(i18n.scanning_products || 'Scanning selected products for images...') + '</span>' +
            '</div>' +
            '<div class="piu-bm-content" style="display:none;"></div>' +
          '</div>' +
          '<div class="piu-bm-footer" style="display:none;"></div>' +
        '</div>' +
      '</div>';

    $('body').append(html);
    return $('#piu-bulk-modal-backdrop');
  }

  function openBulkModal(productIds, options) {
    var $backdrop = getOrCreateModal();
    isBulkProcessing = false;
    scannedData = null;
    bulkModalOptions = options || {};
    modalSelectedImageIds = {};
    bulkSuccessImageIds = [];

    var subTitle = '';
    if (bulkModalOptions.selectedImageIds && bulkModalOptions.selectedImageIds.length) {
      var imgCount = bulkModalOptions.selectedImageIds.length;
      subTitle = imgCount + ' ' + (imgCount === 1 ? 'image targeted' : 'images targeted') + ' across ' + productIds.length + ' ' + (productIds.length === 1 ? 'product' : 'products');
    } else {
      subTitle = productIds.length + ' ' + (i18n.products_selected || 'products selected');
    }

    $backdrop.find('.piu-bm-subtitle').text(subTitle);
    $backdrop.find('.piu-bm-loading').show();
    $backdrop.find('.piu-bm-content').hide().empty();
    $backdrop.find('.piu-bm-footer').hide().empty();
    $backdrop.fadeIn(200);

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_get_products_images',
        nonce: window.prodaiim_ajax.nonce,
        product_ids: productIds,
      },
      success: function (res) {
        if (res.success) {
          scannedData = res.data;
          renderBulkModal(res.data);
        } else {
          renderBulkModalError(res.data && res.data.message ? res.data.message : i18n.req_failed || 'Error retrieving product data.');
        }
      },
      error: function () {
        renderBulkModalError(i18n.req_failed || 'Failed to scan selected products.');
      },
    });
  }

  function renderBulkModalError(message) {
    var $backdrop = $('#piu-bulk-modal-backdrop');
    $backdrop.find('.piu-bm-loading').hide();
    $backdrop.find('.piu-bm-content').show().html(
      '<div class="piu-empty-state"><div class="piu-empty-desc piu-text-danger">' + escapeHtml(message) + '</div></div>'
    );
    $backdrop.find('.piu-bm-footer').show().html(
      '<button type="button" class="piu-btn-secondary piu-bm-close-btn">' + escapeHtml(i18n.close || 'Close') + '</button>'
    );
  }

  function renderBulkModal(data) {
    var $backdrop = $('#piu-bulk-modal-backdrop');
    var $content = $backdrop.find('.piu-bm-content');
    var $footer = $backdrop.find('.piu-bm-footer');

    $backdrop.find('.piu-bm-loading').hide();

    if (!data.total_images) {
      $content.show().html(
        '<div class="piu-empty-state">' +
          '<div class="piu-empty-icon">' +
            '<svg class="piu-icon-lg" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>' +
          '</div>' +
          '<div class="piu-empty-content">' +
            '<div class="piu-empty-title">' + escapeHtml(i18n.no_images_found || 'No eligible images found') + '</div>' +
            '<div class="piu-empty-desc">' + escapeHtml(i18n.no_images_assigned || 'None of the selected products have Featured or Gallery images assigned.') + '</div>' +
          '</div>' +
        '</div>'
      );
      $footer.show().html(
        '<button type="button" class="piu-btn-secondary piu-bm-close-btn">' + escapeHtml(i18n.close || 'Close') + '</button>'
      );
      return;
    }

    // Initialize selected image IDs map
    modalSelectedImageIds = {};
    var initialTargets = (bulkModalOptions && bulkModalOptions.selectedImageIds && bulkModalOptions.selectedImageIds.length)
      ? bulkModalOptions.selectedImageIds
      : null;

    data.products.forEach(function (p) {
      if (!p.images || !p.images.length) return;
      p.images.forEach(function (img) {
        if (initialTargets) {
          if (initialTargets.indexOf(img.id) !== -1) {
            modalSelectedImageIds[img.id] = true;
          }
        } else {
          // Default selection if no specific targets
          if (img.is_upscaled) return;
          modalSelectedImageIds[img.id] = true;
        }
      });
    });

    var noImageProducts = data.products.filter(function (p) {
      return !p.images || !p.images.length;
    });

    var statsHtml = '';
    if (initialTargets && initialTargets.length > 0) {
      statsHtml =
        '<div class="piu-bm-stats-bar">' +
          '<span class="piu-stat-badge" id="piu-bm-stat-selected-count" style="background: #2563eb; color: #ffffff; font-weight: 700;">' + initialTargets.length + ' ' + (initialTargets.length === 1 ? escapeHtml(i18n.image_selected || 'Image Selected') : escapeHtml(i18n.images_selected || 'Images Selected')) + '</span>' +
          '<span class="piu-stat-badge piu-stat-total" id="piu-bm-stat-products-count" style="background: #141416; color: #d4d4d8; border: 1px solid #27272b; font-weight: 600;">' + data.products.length + ' ' + (data.products.length === 1 ? escapeHtml(i18n.product_selected || 'Product Selected') : escapeHtml(i18n.products_selected || 'Products Selected')) + '</span>' +
        '</div>';
    } else {
      statsHtml =
        '<div class="piu-bm-stats-bar">' +
          '<span class="piu-stat-badge" id="piu-bm-stat-selected-count" style="background: #2563eb; color: #ffffff; font-weight: 700;">0 Images Selected</span>' +
          '<span class="piu-stat-badge piu-stat-total" id="piu-bm-stat-products-count" style="background: #141416; color: #d4d4d8; border: 1px solid #27272b; font-weight: 600;">0 Products Selected</span>' +
          '<span class="piu-stat-badge piu-stat-total">' + data.total_images + ' ' + escapeHtml(i18n.total_images || 'Total Images') + '</span>' +
          (data.low_res_count > 0 ? '<span class="piu-stat-badge piu-stat-warn">' + data.low_res_count + ' ' + escapeHtml(i18n.low_res_label || 'Low Res (< 1000px)') + '</span>' : '<span class="piu-stat-badge piu-stat-ok">' + escapeHtml(i18n.all_high_res || 'All High Res') + '</span>') +
          (data.already_upscaled_count > 0 ? '<span class="piu-stat-badge piu-stat-done">' + data.already_upscaled_count + ' ' + escapeHtml(i18n.already_upscaled || 'Already Upscaled') + '</span>' : '') +
        '</div>';
    }

    var bannerHtml = '';
    if (noImageProducts.length > 0) {
      var skipMsg = noImageProducts.length === 1
        ? escapeHtml(i18n.one_product_no_images || '1 product has no images and will be skipped.')
        : noImageProducts.length + ' ' + escapeHtml(i18n.n_products_no_images || 'products have no images and will be skipped.');
      bannerHtml +=
        '<div class="piu-bm-banner piu-bm-banner-warn">' +
          '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>' +
          '<span>' + skipMsg + '</span>' +
        '</div>';
    }

    var scopeControlHtml = (initialTargets && initialTargets.length > 0)
      ? '<div class="piu-bm-field">' +
          '<label class="piu-control-label">' + escapeHtml(i18n.target_scope || 'Target Scope:') + '</label>' +
          '<div style="padding: 7px 12px; background: rgba(37, 99, 235, 0.14); border: 1px solid rgba(37, 99, 235, 0.35); border-radius: 8px; color: #93c5fd; font-size: 13px; font-weight: 600; font-variant-numeric: tabular-nums;">' +
            escapeHtml(i18n.selected_images_only || 'Selected images only') + ' (' + initialTargets.length + ')' +
          '</div>' +
          '<input type="hidden" id="piu-bm-image-scope" value="all">' +
        '</div>'
      : '<div class="piu-bm-field">' +
          '<label class="piu-control-label">' + escapeHtml(i18n.images_to_upscale || 'Images to Upscale:') + '</label>' +
          '<select id="piu-bm-image-scope" class="piu-select">' +
            '<option value="all" selected>' + escapeHtml(i18n.scope_all || 'All images in each product') + '</option>' +
            '<option value="primary">' + escapeHtml(i18n.scope_primary || 'Primary (Featured) image only') + '</option>' +
          '</select>' +
        '</div>';

    var controlsHtml =
      '<div class="piu-bm-controls-panel">' +
        '<div class="piu-bm-controls-row">' +
          scopeControlHtml +
          '<div class="piu-bm-field">' +
            '<label class="piu-control-label">' + escapeHtml(i18n.upscale_factor_label || 'Upscale Factor:') + '</label>' +
            '<select id="piu-bm-scale" class="piu-select">' +
              '<option value="2">' + escapeHtml(i18n.scale_2x || '2x - Fast (Double Resolution)') + '</option>' +
              '<option value="4" selected>' + escapeHtml(i18n.scale_4x || '4x - High Detail (Quadruple)') + '</option>' +
              '<option value="8">' + escapeHtml(i18n.scale_8x || '8x - Ultra HD (Max Quality)') + '</option>' +
            '</select>' +
          '</div>' +
        '</div>' +
        '<div class="piu-bm-controls-row">' +
          '<div class="piu-bm-field">' +
            '<label class="piu-control-label">' + escapeHtml(i18n.texture_preset_label || 'Preset Mode:') + '</label>' +
            '<select id="piu-bm-texture" class="piu-select">' +
              '<option value="">' + escapeHtml(i18n.texture_none || 'Standard Product') + '</option>' +
              '<option value="Model">' + escapeHtml(i18n.texture_model || 'Model / Portrait') + '</option>' +
            '</select>' +
          '</div>' +
          '<div class="piu-bm-field piu-bm-field-empty"></div>' +
        '</div>' +
        '<div class="piu-bm-options-grid">' +
          '<label class="piu-checkbox-label" title="' + escapeHtml(i18n.safe_mode_title || 'Creates a new media attachment file instead of permanently overwriting') + '">' +
            '<input type="checkbox" id="piu-bm-safe-mode" ' + ((window.prodaiim_ajax && window.prodaiim_ajax.default_safe_mode) ? 'checked' : '') + '>' +
            '<strong>' + escapeHtml(i18n.safe_duplication || 'Safe Duplication:') + '</strong> ' + escapeHtml(i18n.safe_mode_desc || 'Preserve original files') +
          '</label>' +
          '<label class="piu-checkbox-label" id="piu-bm-set-primary-wrapper" style="' + ((window.prodaiim_ajax && window.prodaiim_ajax.default_safe_mode) ? '' : 'opacity: 0.6; cursor: not-allowed;') + '" title="' + ((window.prodaiim_ajax && window.prodaiim_ajax.default_safe_mode) ? '' : escapeHtml(i18n.not_needed_overwrite || 'Not needed when overwriting original')) + '">' +
            '<input type="checkbox" id="piu-bm-set-primary" ' + ((window.prodaiim_ajax && window.prodaiim_ajax.default_safe_mode) ? 'checked' : 'disabled') + '>' +
            '<span>' + escapeHtml(i18n.set_as_featured || 'Set upscaled image as main featured image') + '</span>' +
          '</label>' +
          '<label class="piu-checkbox-label">' +
            '<input type="checkbox" id="piu-bm-skip-upscaled" ' + (data.already_upscaled_count > 0 ? 'checked' : '') + '>' +
            escapeHtml(i18n.skip_upscaled || 'Skip already upscaled images') +
          '</label>' +
          '<label class="piu-checkbox-label">' +
            '<input type="checkbox" id="piu-bm-only-low-res">' +
            escapeHtml(i18n.only_low_res || 'Only upscale low-resolution images (< 1000px)') +
          '</label>' +
        '</div>' +
      '</div>';

    // Batch size / queue info banner container
    var queueInfoHtml = '<div id="piu-bm-queue-info"></div>';

    // Preview Toolbar
    var previewToolbarHtml =
      '<div class="piu-bm-preview-toolbar">' +
        '<span class="piu-bm-toolbar-title">' + escapeHtml(i18n.images_preview || 'Images Preview') + '</span>' +
        '<div class="piu-bm-toolbar-actions">' +
          '<button type="button" class="piu-bm-btn-link piu-bm-all-select-btn" title="Select all images">' + escapeHtml(i18n.select_all || 'Select All') + '</button>' +
          '<button type="button" class="piu-bm-btn-link piu-bm-all-lowres-btn" title="Select only low-resolution images">' + escapeHtml(i18n.low_res_only || 'Low-Res Only') + '</button>' +
          '<button type="button" class="piu-bm-btn-link piu-bm-all-deselect-btn" title="Deselect all images">' + escapeHtml(i18n.deselect_all || 'Deselect All') + '</button>' +
        '</div>' +
      '</div>';

    // Products breakdown preview
    var previewHtml = '<div class="piu-bm-products-preview">';

    data.products.forEach(function (p) {
      if (!p.images || !p.images.length) {
        previewHtml +=
          '<div class="piu-bm-product-item piu-bm-product-empty" data-product-id="' + p.id + '">' +
            '<div class="piu-bm-prod-head">' +
              '<div class="piu-bm-prod-left">' +
                '<strong class="piu-bm-product-name">' + escapeHtml(p.title) + '</strong>' +
                '<span class="piu-stat-badge piu-stat-warn">' + escapeHtml(i18n.zero_images_skipped || '0 images — skipped') + '</span>' +
              '</div>' +
            '</div>' +
          '</div>';
        return;
      }

      previewHtml +=
        '<div class="piu-bm-product-item" data-product-id="' + p.id + '">' +
          '<div class="piu-bm-prod-head">' +
            '<div class="piu-bm-prod-left">' +
              '<strong class="piu-bm-product-name">' + escapeHtml(p.title) + '</strong>' +
              '<span class="piu-text-xs piu-text-muted">(' + p.images.length + ' ' + escapeHtml(i18n.images_label || 'images') + ')</span>' +
            '</div>' +
            '<div class="piu-bm-prod-actions">' +
              '<button type="button" class="piu-bm-prod-btn" data-action="select" data-product-id="' + p.id + '">' + escapeHtml(i18n.select_all || 'Select All') + '</button>' +
              '<span class="piu-bm-prod-sep">&bull;</span>' +
              '<button type="button" class="piu-bm-prod-btn" data-action="deselect" data-product-id="' + p.id + '">' + escapeHtml(i18n.deselect || 'Deselect') + '</button>' +
            '</div>' +
          '</div>' +
          '<div class="piu-bm-product-thumbs">';

      p.images.forEach(function (img) {
        var pill = img.role === 'primary' ? '<span class="piu-chip-role">' + escapeHtml(i18n.chip_main || 'Main') + '</span>' : '';
        var warn = img.is_low_res ? '<span class="piu-chip-warn">&lt;1k</span>' : '';
        var done = img.is_upscaled ? '<span class="piu-chip-done">✓</span>' : '';

        var isSelected = !!modalSelectedImageIds[img.id];
        var chipClass = 'piu-bm-thumb-chip' + (isSelected ? ' piu-chip-selected' : ' piu-chip-excluded');
        var chipTitle = (img.width ? img.width + 'x' + img.height + 'px' : '') + (isSelected ? ' (Click to deselect)' : ' (Click to select)');

        previewHtml +=
          '<div class="' + chipClass + '" data-image-id="' + img.id + '" data-product-id="' + p.id + '" data-role="' + img.role + '" data-low-res="' + (img.is_low_res ? '1' : '0') + '" data-upscaled="' + (img.is_upscaled ? '1' : '0') + '" title="' + escapeHtml(chipTitle) + '">' +
            '<img src="' + escapeHtml(img.thumb_src) + '" alt="">' +
            pill + warn + done +
          '</div>';
      });

      previewHtml += '</div></div>';
    });
    previewHtml += '</div>';

    // Error banner container for runtime errors (like credit exhaustion)
    var runtimeErrorHtml = '<div id="piu-bm-runtime-error" style="display:none;"></div>';

    // Live progress section (hidden until start)
    var progressHtml =
      '<div class="piu-bm-progress-wrap" style="display:none;">' +
        '<div class="piu-bm-progress-header">' +
          '<div class="piu-bm-progress-text">' + escapeHtml(i18n.preparing_queue || 'Preparing queue...') + '</div>' +
          '<div class="piu-bm-progress-pct">0%</div>' +
        '</div>' +
        '<div class="piu-bulk-progress-bar"><div class="piu-bulk-progress-fill" style="width:0%;"></div></div>' +
        '<div class="piu-bm-active-item"></div>' +
        '<div id="piu-bm-failed-box" style="display:none; margin-top:12px;"></div>' +
      '</div>';

    $content.show().html(statsHtml + bannerHtml + controlsHtml + queueInfoHtml + previewToolbarHtml + previewHtml + runtimeErrorHtml + progressHtml);

    // Build footer buttons
    var footerHtml =
      '<div class="piu-bm-footer-left">' +
        '<button type="button" class="piu-btn-secondary piu-bm-close-btn">' + escapeHtml(i18n.cancel || 'Cancel') + '</button>' +
      '</div>' +
      '<div class="piu-bm-footer-right">';

    if (data.has_action_scheduler) {
      footerHtml +=
        '<button type="button" class="piu-btn-secondary piu-bm-queue-bg-btn" title="' + escapeHtml(i18n.queue_bg_title || 'Run in background via WooCommerce Action Scheduler') + '">' +
          '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' +
          '<span>' + escapeHtml(i18n.queue_background || 'Queue in Background') + '</span>' +
        '</button>';
    }

    footerHtml +=
      '<button type="button" class="piu-btn-primary piu-bm-start-btn">' +
        '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>' +
        '<span class="piu-bm-start-label">' + escapeHtml(i18n.upscale_images || 'Upscale Images') + '</span>' +
      '</button>' +
    '</div>';

    $footer.show().html(footerHtml);

    // Auto apply options if requested (e.g. from Catalog Audit)
    if (bulkModalOptions && bulkModalOptions.onlyLowRes) {
      $('#piu-bm-only-low-res').prop('checked', true);
    }

    // Initial queue calculation and audit table synchronization
    recalculateQueue();
    syncModalSelectionToAuditTable();
  }

  // Helper to compute candidates strictly based on user's active selections (deduplicated by attachment ID)
  function getCandidateQueue() {
    if (!scannedData || !scannedData.products) return [];

    var queue = [];
    var seenKeys = {};
    var isSafeMode = $('#piu-bm-safe-mode').is(':checked');

    scannedData.products.forEach(function (p) {
      if (!p.images || !p.images.length) return;

      p.images.forEach(function (img) {
        // In safe mode (duplication), each product needs its own reference linked.
        // In replace mode (default), the file is overwritten in-place, so deduplicating by attachment ID prevents duplicate API work.
        var key = isSafeMode ? (p.id + '_' + img.id) : String(img.id);
        if (modalSelectedImageIds[img.id] && !seenKeys[key]) {
          seenKeys[key] = true;
          queue.push({
            id: img.id,
            productId: p.id,
            productTitle: p.title,
            productEditUrl: p.edit_url || '',
            role: img.role,
            thumbSrc: img.thumb_src,
          });
        }
      });
    });

    return queue;
  }

  function syncModalSelectionToAuditTable() {
    if (!$('#piu-audit-results-card').length) return;

    // Apply success UI for successfully upscaled images
    bulkSuccessImageIds.forEach(function(imgId) {
      var $btn = $('.piu-audit-quick-upscale-btn[data-image-id="' + imgId + '"]');
      if ($btn.length) {
        var upscaledBadge = '<span class="piu-status-pill piu-status-done" style="padding:4px 8px; font-size:11px; font-weight:600; display:inline-flex; align-items:center; background:#d1fae5; color:#065f46; border:1px solid #34d399; border-radius:12px;"><svg class="piu-icon-sm" style="width:12px;height:12px;margin-right:4px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span>';
        $btn.replaceWith(upscaledBadge);
        
        var $cb = $('.piu-audit-product-cb[data-image-id="' + imgId + '"]');
        if ($cb.length) {
            $cb.replaceWith('<svg class="piu-icon-sm" style="width:16px;height:16px;color:#10b981;margin:auto;display:block;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>');
        }
      }
    });

    var queue = getCandidateQueue();
    var queueImageIds = {};
    queue.forEach(function (item) {
      queueImageIds[item.id] = true;
    });

    $('.piu-audit-product-cb').each(function () {
      var imgId = parseInt($(this).data('image-id'), 10);
      if (imgId) {
        $(this).prop('checked', !!queueImageIds[imgId]);
      }
    });

    updateAuditSelectedCount(queue.length);
  }

  function recalculateQueue() {
    var queue = getCandidateQueue();
    var count = queue.length;
    var $startBtn = $('.piu-bm-start-btn');
    var $startLabel = $('.piu-bm-start-label');
    var $info = $('#piu-bm-queue-info');

    // 1. Dynamically update Modal Header Subtitle with exact count
    var uniqueProductIds = [];
    queue.forEach(function (item) {
      if (uniqueProductIds.indexOf(item.productId) === -1) {
        uniqueProductIds.push(item.productId);
      }
    });
    var pCount = uniqueProductIds.length;
    var subText = count === 0
      ? '0 images targeted'
      : count + ' ' + (count === 1 ? 'image targeted' : 'images targeted') +
        (pCount > 0 ? ' across ' + pCount + ' ' + (pCount === 1 ? 'product' : 'products') : '');
    $('#piu-bulk-modal-backdrop .piu-bm-subtitle').text(subText);

    // 2. Dynamically update Stats Bar badges
    var $statSelected = $('#piu-bm-stat-selected-count');
    if ($statSelected.length) {
      $statSelected.text(count + ' ' + (count === 1 ? 'Image Selected' : 'Images Selected'));
      if (count > 0) {
        $statSelected.css({'background': '#2563eb', 'color': '#ffffff'});
      } else {
        $statSelected.css({'background': '#1c1c1f', 'color': '#a1a1aa'});
      }
    }

    var $statProducts = $('#piu-bm-stat-products-count');
    if ($statProducts.length) {
      $statProducts.text(pCount + ' ' + (pCount === 1 ? 'Product Selected' : 'Products Selected'));
    }

    // 3. Dynamically update start button label & state
    if (count === 0) {
      $startLabel.text(i18n.nothing_to_upscale || 'Nothing to Upscale');
      $startBtn.attr('disabled', 'disabled').addClass('disabled');
      $info.html(
        '<div class="piu-bm-banner piu-bm-banner-info">' +
          '<span>' + escapeHtml(i18n.no_match_criteria || 'No images selected. Click on thumbnails or use Select All above to queue images.') + '</span>' +
        '</div>'
      );
    } else {
      $startLabel.text(count === 1
        ? escapeHtml(i18n.upscale_one || 'Upscale 1 Image')
        : 'Upscale ' + count + ' Images'
      );
      $startBtn.removeAttr('disabled').removeClass('disabled');

      if (count > 20) {
        $info.html(
          '<div class="piu-bm-banner piu-bm-banner-info">' +
            '<span>' + escapeHtml((i18n.large_batch_info || 'This batch includes %d images. Running live may take several minutes. You can also click Queue in Background.').replace('%d', count)) + '</span>' +
          '</div>'
        );
      } else {
        $info.empty();
      }
    }
  }

  // Recalculate queue and update chips on scope change
  $(document).on('change', '#piu-bm-image-scope', function () {
    if (isBulkProcessing || !scannedData) return;
    var scope = $(this).val(); // 'all' or 'primary'
    var onlyLowRes = $('#piu-bm-only-low-res').is(':checked');
    var skipUpscaled = $('#piu-bm-skip-upscaled').is(':checked');

    scannedData.products.forEach(function (p) {
      if (!p.images) return;
      p.images.forEach(function (img, idx) {
        if (scope === 'primary') {
          if (img.role === 'primary' || idx === 0) {
            if (!(skipUpscaled && img.is_upscaled) && !(onlyLowRes && !img.is_low_res)) {
              modalSelectedImageIds[img.id] = true;
              $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').addClass('piu-chip-selected').removeClass('piu-chip-excluded');
            }
          } else {
            delete modalSelectedImageIds[img.id];
            $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
          }
        } else {
          // 'all'
          if (!(skipUpscaled && img.is_upscaled) && !(onlyLowRes && !img.is_low_res)) {
            modalSelectedImageIds[img.id] = true;
            $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').addClass('piu-chip-selected').removeClass('piu-chip-excluded');
          }
        }
      });
    });

    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  // Filter checkboxes change
  $(document).on('change', '#piu-bm-skip-upscaled, #piu-bm-only-low-res', function () {
    if (isBulkProcessing || !scannedData) return;
    var skipUpscaled = $('#piu-bm-skip-upscaled').is(':checked');
    var onlyLowRes = $('#piu-bm-only-low-res').is(':checked');
    var scope = $('#piu-bm-image-scope').val() || 'all';

    scannedData.products.forEach(function (p) {
      if (!p.images) return;
      p.images.forEach(function (img, idx) {
        if (scope === 'primary' && !(img.role === 'primary' || idx === 0)) {
          delete modalSelectedImageIds[img.id];
          $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
          return;
        }

        if (skipUpscaled && img.is_upscaled) {
          delete modalSelectedImageIds[img.id];
          $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
        } else if (onlyLowRes && !img.is_low_res) {
          delete modalSelectedImageIds[img.id];
          $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
        } else {
          modalSelectedImageIds[img.id] = true;
          $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').addClass('piu-chip-selected').removeClass('piu-chip-excluded');
        }
      });
    });

    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  // Interactive toggle on image chips in the modal preview
  $(document).on('click', '.piu-bm-thumb-chip', function (e) {
    if (isBulkProcessing) return; // Do not toggle during live processing
    var $chip = $(this);
    var imageId = parseInt($chip.data('image-id'), 10);
    if (!imageId) return;

    if (modalSelectedImageIds[imageId]) {
      // User clicks selected chip to DESELECT it
      delete modalSelectedImageIds[imageId];
      $chip.removeClass('piu-chip-selected').addClass('piu-chip-excluded');
      $chip.attr('title', ($chip.attr('title') || '').replace('(Click to deselect)', '(Click to select)'));
    } else {
      // User clicks excluded chip to SELECT it
      modalSelectedImageIds[imageId] = true;
      $chip.addClass('piu-chip-selected').removeClass('piu-chip-excluded');
      $chip.attr('title', ($chip.attr('title') || '').replace('(Click to select)', '(Click to deselect)'));
    }

    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  // Product-level Select All / Deselect
  $(document).on('click', '.piu-bm-prod-btn', function (e) {
    e.preventDefault();
    if (isBulkProcessing || !scannedData) return;
    var action = $(this).data('action');
    var productId = parseInt($(this).data('product-id'), 10);
    if (!productId) return;

    var product = scannedData.products.find(function (p) { return p.id === productId; });
    if (!product || !product.images) return;

    product.images.forEach(function (img) {
      if (action === 'select') {
        modalSelectedImageIds[img.id] = true;
        $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').addClass('piu-chip-selected').removeClass('piu-chip-excluded');
      } else {
        delete modalSelectedImageIds[img.id];
        $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
      }
    });

    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  // Global toolbar Select All / Deselect All / Low-Res Only
  $(document).on('click', '.piu-bm-all-select-btn', function (e) {
    e.preventDefault();
    if (isBulkProcessing || !scannedData) return;
    scannedData.products.forEach(function (p) {
      if (!p.images) return;
      p.images.forEach(function (img) {
        modalSelectedImageIds[img.id] = true;
      });
    });
    $('.piu-bm-thumb-chip').addClass('piu-chip-selected').removeClass('piu-chip-excluded');
    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  $(document).on('click', '.piu-bm-all-deselect-btn', function (e) {
    e.preventDefault();
    if (isBulkProcessing) return;
    modalSelectedImageIds = {};
    $('.piu-bm-thumb-chip').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  $(document).on('click', '.piu-bm-all-lowres-btn', function (e) {
    e.preventDefault();
    if (isBulkProcessing || !scannedData) return;
    modalSelectedImageIds = {};
    scannedData.products.forEach(function (p) {
      if (!p.images) return;
      p.images.forEach(function (img) {
        if (img.is_low_res) {
          modalSelectedImageIds[img.id] = true;
          $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').addClass('piu-chip-selected').removeClass('piu-chip-excluded');
        } else {
          $('.piu-bm-thumb-chip[data-image-id="' + img.id + '"]').removeClass('piu-chip-selected').addClass('piu-chip-excluded');
        }
      });
    });
    recalculateQueue();
    syncModalSelectionToAuditTable();
  });

  // Handle Safe Duplication toggle state UI
  $(document).on('change', '#piu-bm-safe-mode', function () {
    if ($(this).is(':checked')) {
      $('#piu-bm-set-primary').prop('disabled', false);
      $('#piu-bm-set-primary-wrapper').css({'opacity': '1', 'cursor': 'pointer'}).attr('title', '');
    } else {
      $('#piu-bm-set-primary').prop('disabled', true);
      $('#piu-bm-set-primary-wrapper').css({'opacity': '0.6', 'cursor': 'not-allowed'}).attr('title', i18n.not_needed_overwrite || 'Not needed when overwriting original');
    }
  });

  $(document).on('change', '.piu-global-safe-mode', function () {
    if ($(this).is(':checked')) {
      $('.piu-set-primary-checkbox').prop('disabled', false);
      $('.piu-set-primary-compact').css({ 'opacity': '1', 'cursor': 'pointer' }).attr('title', i18n.set_main_image || 'Set as Main Product Image');
    } else {
      $('.piu-set-primary-checkbox').prop('disabled', true);
      $('.piu-set-primary-compact').css({ 'opacity': '0.4', 'cursor': 'not-allowed' }).attr('title', i18n.not_needed_overwrite || 'Not needed when overwriting original file');
    }
  });

  // Close modal event
  $(document).on('click', '.piu-bm-close, .piu-bm-close-btn', function (e) {
    e.preventDefault();
    if (isBulkProcessing) {
      if (!confirm(i18n.cancel_confirm || 'Upscaling is in progress. Are you sure you want to cancel remaining items?')) {
        return;
      }
    }
    isBulkProcessing = false;
    syncModalSelectionToAuditTable();
    $('#piu-bulk-modal-backdrop').fadeOut(200);
  });

  // Action Scheduler Background Submission
  $(document).on('click', '.piu-bm-queue-bg-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    if ($btn.prop('disabled')) return;

    var scale     = $('#piu-bm-scale').val() || 2;
    var texture   = $('#piu-bm-texture').val() || '';
    var safeMode  = $('#piu-bm-safe-mode').is(':checked') ? 'true' : 'false';
    var scope     = $('#piu-bm-image-scope').val() || 'all';
    
    var setPrimary   = $('#piu-bm-set-primary').is(':checked') ? 'true' : 'false';
    var skipUpscaled = $('#piu-bm-skip-upscaled').is(':checked') ? 'true' : 'false';
    var onlyLowRes   = $('#piu-bm-only-low-res').is(':checked') ? 'true' : 'false';

    // Collect product IDs and selected image IDs
    var productIds = [];
    var selectedImgIds = [];
    if (scannedData && scannedData.products) {
      scannedData.products.forEach(function (p) {
        if (p.id && productIds.indexOf(parseInt(p.id, 10)) === -1) {
          productIds.push(parseInt(p.id, 10));
        }
      });
    } else {
      $('.piu-audit-product-cb:checked').each(function () {
        var pid = parseInt($(this).val(), 10);
        if (pid && productIds.indexOf(pid) === -1) productIds.push(pid);
      });
    }

    if (modalSelectedImageIds) {
      Object.keys(modalSelectedImageIds).forEach(function (id) {
        if (modalSelectedImageIds[id]) {
          selectedImgIds.push(parseInt(id, 10));
        }
      });
    }

    var originalBtnText = $btn.text();
    $btn.prop('disabled', true).text(i18n.queueing || 'Queueing in background...');

    $.post(prodaiim_ajax.ajax_url, {
      action: 'prodaiim_queue_background_upscale',
      nonce: prodaiim_ajax.nonce,
      scale: scale,
      texture: texture,
      safe_mode: safeMode,
      scope: scope,
      set_primary: setPrimary,
      skip_upscaled: skipUpscaled,
      only_low_res: onlyLowRes,
      product_ids: productIds,
      selected_image_ids: selectedImgIds
    }).done(function (res) {
      $btn.prop('disabled', false).text(originalBtnText);
      if (res && res.success) {
        alert(res.data && res.data.message ? res.data.message : 'Successfully queued for background upscaling.');
        $('#piu-bulk-modal-backdrop').fadeOut(200);
        if (typeof window.location.reload === 'function') {
          window.location.reload();
        }
      } else {
        alert(res && res.data && res.data.message ? res.data.message : 'Failed to queue background jobs.');
      }
    }).fail(function () {
      $btn.prop('disabled', false).text(originalBtnText);
      alert('Network error while scheduling background jobs.');
    });
  });

  // Start Live In-Modal Bulk Upscale
  $(document).on('click', '.piu-bm-start-btn', function (e) {
    e.preventDefault();
    var queue = getCandidateQueue();

    if (!queue.length) {
      alert(i18n.no_match_criteria || 'No images match the selected filter criteria.');
      return;
    }

    var scale      = parseInt($('#piu-bm-scale').val(), 10) || 2;
    var texture    = $('#piu-bm-texture').val() || '';
    var safeMode   = $('#piu-bm-safe-mode').is(':checked');
    var setPrimary = $('#piu-bm-set-primary').is(':checked');

    currentBulkOptions = {
      scale: scale,
      texture: texture,
      safeMode: safeMode,
      setPrimary: setPrimary,
    };
    currentBulkFailedItems = [];

    startBulkProcessing(queue, currentBulkOptions);
  });

  function startBulkProcessing(queue, options) {
    isBulkProcessing = true;
    currentBulkQueue = queue;

    // Lock controls
    $('#piu-bm-scale, #piu-bm-texture, #piu-bm-image-scope, .piu-bm-options-grid input').attr('disabled', 'disabled');
    $('.piu-bm-start-btn, .piu-bm-queue-bg-btn, .piu-bm-retry-failed-btn').attr('disabled', 'disabled').addClass('disabled');
    $('#piu-bm-runtime-error').hide().empty();
    $('#piu-bm-failed-box').hide().empty();

    var $progressWrap = $('.piu-bm-progress-wrap');
    var $progressFill = $('.piu-bulk-progress-fill');
    var $progressText = $('.piu-bm-progress-text');
    var $progressPct  = $('.piu-bm-progress-pct');
    var $activeItem   = $('.piu-bm-active-item');

    $progressWrap.slideDown(200);

    var total        = queue.length;
    var currentIndex = 0;
    var successCount = 0;
    var failedCount  = 0;
    var webpProtectedCount = 0;

    function processNextItem() {
      if (!isBulkProcessing) {
        return; // Cancelled
      }

      if (currentIndex >= total) {
        // Complete
        isBulkProcessing = false;
        $progressFill.css('width', '100%');
        $progressPct.text('100%');

        var summaryHtml = '<strong>' + escapeHtml(i18n.batch_completed || 'Batch upscale completed!') + '</strong> (' + successCount + ' succeeded, ' + failedCount + ' failed)';
        if (currentBulkFailedItems.length > 0) {
          summaryHtml += ' <button type="button" class="piu-view-failed-toggle" style="background:none; border:none; color:#ef4444; font-weight:700; text-decoration:underline; cursor:pointer; padding:0 4px; font-size:12px;">' + escapeHtml(i18n.view_failed || 'View Failed Details') + '</button>';
        }
        $progressText.html(summaryHtml);
        if (webpProtectedCount > 0) {
          var bulkCleanupUrl = (window.prodaiim_ajax && window.prodaiim_ajax.cleanup_url) ? window.prodaiim_ajax.cleanup_url : '';
          $activeItem.html(
            '<div class="piu-webp-protected-note">' +
              escapeHtml(webpProtectedCount + ' image(s) kept their original URL because hardcoded references were found and created WebP copies instead.') +
              (bulkCleanupUrl ? ' <a href="' + escapeHtml(bulkCleanupUrl) + '" target="_blank" rel="noopener">' + escapeHtml(i18n.review_cleanup || 'Review in Old Image Cleanup') + ' &rarr;</a>' : '') +
            '</div>'
          );
        } else {
          $activeItem.empty();
        }

        if (currentBulkFailedItems.length > 0) {
          renderBulkFailedBox();
        } else {
          $('#piu-bm-failed-box').hide().empty();
        }

        // Swap action button to Reload Page or Re-scan Catalog
        var isAuditPage = $('#piu-audit-results-card').length > 0;
        var primaryActionBtn = isAuditPage
          ? '<button type="button" class="piu-btn-primary piu-bm-rescan-btn">' +
              '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>' +
              '<span>' + escapeHtml(i18n.re_audit_catalog || 'Re-scan Catalog') + '</span>' +
            '</button>'
          : '<button type="button" class="piu-btn-primary piu-bm-reload-btn">' +
              '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>' +
              '<span>' + escapeHtml(i18n.close_and_reload || 'Close & Reload') + '</span>' +
            '</button>';

        var retryBtn = currentBulkFailedItems.length > 0
          ? '<button type="button" class="piu-btn-secondary piu-bm-retry-failed-btn" style="display: inline-flex; align-items: center; gap: 6px; margin-right: 8px; border-color: #ef4444; color: #ef4444; font-weight: 600;">' +
              '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>' +
              '<span>' + escapeHtml(i18n.retry_failed || 'Retry Failed') + ' (' + currentBulkFailedItems.length + ')</span>' +
            '</button>'
          : '';

        $('.piu-bm-footer-right').html(retryBtn + primaryActionBtn);
        return;
      }

      var item = queue[currentIndex];
      var pct = Math.min(100, Math.round(((currentIndex + 1) / total) * 100));
      $progressFill.css('width', Math.max(pct, 5) + '%');
      $progressPct.text(pct + '%');
      $progressText.text(
        escapeHtml(i18n.upscaling_item || 'Upscaling') + ' ' + (currentIndex + 1) + '/' + total + ': ' +
        item.productTitle + ' (' + (item.role === 'primary' ? escapeHtml(i18n.chip_main || 'Main') : escapeHtml(i18n.chip_gallery || 'Gallery')) + ')'
      );

      // Highlight active chip
      $('.piu-bm-thumb-chip').removeClass('piu-chip-active');
      var $chip = $('.piu-bm-thumb-chip[data-image-id="' + item.id + '"]').addClass('piu-chip-active');

      $activeItem.html(
        '<div class="piu-bm-active-preview">' +
          '<img src="' + escapeHtml(item.thumbSrc) + '" alt="">' +
          '<div class="piu-status-pill piu-status-processing"><svg class="piu-icon-sm piu-animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity="0.25"></circle><path fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg><span>' + escapeHtml(i18n.processing || 'Processing...') + '</span></div>' +
        '</div>'
      );

      runBulkItemUpscale(item, options, function (success, resData) {
        if (!isBulkProcessing) return;

        if (success) {
          successCount++;
          if (resData && resData.webp_protected) {
            webpProtectedCount++;
          }
          bulkSuccessImageIds.push(item.id);
          delete modalSelectedImageIds[item.id];
          $chip.removeClass('piu-chip-active piu-chip-error').addClass('piu-chip-success');
          $chip.find('.piu-chip-warn').remove();
          $chip.attr('title', 'Upscaled successfully');
          if (!$chip.find('.piu-chip-done').length) {
            $chip.append('<span class="piu-chip-done">✓</span>');
          }
        } else {
          failedCount++;
          var errMsg = resData && resData.message ? resData.message : (i18n.req_failed || 'Upscale failed');
          $chip.removeClass('piu-chip-active').addClass('piu-chip-error');
          $chip.attr('title', 'Failed: ' + errMsg);
          currentBulkFailedItems.push({
            id: item.id,
            productId: item.productId,
            productTitle: item.productTitle,
            productEditUrl: item.productEditUrl || '',
            role: item.role,
            thumbSrc: item.thumbSrc,
            error: errMsg,
          });

          // Credit exhaustion / account block interception
          var isNoCredits = (resData && resData.code === 'no_credits') || (errMsg && errMsg.toLowerCase().indexOf('credit') !== -1);
          var isBlocked = (resData && resData.code === 'account_blocked') || (errMsg && errMsg.toLowerCase().indexOf('blocked') !== -1);

          if (isNoCredits || isBlocked) {
            isBulkProcessing = false;
            if (isNoCredits) {
              showCreditLimitModal(errMsg);
            }
            $('#piu-bm-runtime-error').show().html(
              '<div class="piu-bm-banner piu-bm-banner-error">' +
                '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>' +
                '<span>' + escapeHtml(errMsg) + '</span>' +
              '</div>'
            );
            $progressText.html('<strong class="piu-text-danger">' + escapeHtml(errMsg) + '</strong>');
            $('.piu-bm-footer-right').html(
              '<button type="button" class="piu-btn-secondary piu-bm-close-btn">' + escapeHtml(i18n.close || 'Close') + '</button>'
            );
            return;
          }
        }

        currentIndex++;
        processNextItem();
      });
    }

    processNextItem();
  }

  function renderBulkFailedBox() {
    if (!currentBulkFailedItems || !currentBulkFailedItems.length) {
      $('#piu-bm-failed-box').hide().empty();
      return;
    }

    var html =
      '<div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px; padding: 12px; margin-top: 10px;">' +
        '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">' +
          '<span style="font-weight:700; color:#fca5a5; font-size:12px;">' + escapeHtml(i18n.failed_items_title || 'Failed Items Breakdown') + ' (' + currentBulkFailedItems.length + '):</span>' +
          '<button type="button" class="piu-view-failed-toggle" style="background:none; border:none; color:#a1a1aa; font-size:11px; cursor:pointer; text-decoration:underline;">' + escapeHtml(i18n.hide_failed || 'Hide Details') + '</button>' +
        '</div>' +
        '<div style="max-height: 160px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px;">';

    currentBulkFailedItems.forEach(function (f) {
      var prodLink = f.productEditUrl
        ? '<a href="' + escapeHtml(f.productEditUrl) + '" target="_blank" style="color:#60a5fa; text-decoration:underline; font-weight:600;">' + escapeHtml(f.productTitle) + ' ↗</a>'
        : '<span style="font-weight:600; color:#f5f5f4;">' + escapeHtml(f.productTitle) + '</span>';

      html +=
        '<div style="display:flex; align-items:center; gap:8px; background:#0b0b0c; border:1px solid #27272b; border-radius:6px; padding:6px 10px; font-size:12px;">' +
          (f.thumbSrc ? '<img src="' + escapeHtml(f.thumbSrc) + '" style="width:28px; height:28px; object-fit:cover; border-radius:4px; border:1px solid #27272b; flex-shrink:0;">' : '') +
          '<div style="flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' +
            prodLink + ' <span style="color:#a1a1aa; font-size:11px;">(' + escapeHtml(f.role === 'primary' ? (i18n.chip_main || 'Main') : (i18n.chip_gallery || 'Gallery')) + ')</span>' +
          '</div>' +
          '<div style="color:#fca5a5; font-size:11px; font-weight:500; text-align:right; max-width:48%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="' + escapeHtml(f.error) + '">' +
            escapeHtml(f.error) +
          '</div>' +
        '</div>';
    });

    html +=
        '</div>' +
      '</div>';

    $('#piu-bm-failed-box').html(html).slideDown(200);
  }

  $(document).on('click', '.piu-view-failed-toggle', function (e) {
    e.preventDefault();
    $('#piu-bm-failed-box').slideToggle(200);
  });

  $(document).on('click', '.piu-bm-retry-failed-btn', function (e) {
    e.preventDefault();
    if (isBulkProcessing || !currentBulkFailedItems.length) return;

    var retryQueue = currentBulkFailedItems.slice();
    currentBulkFailedItems = [];
    $('#piu-bm-failed-box').slideUp(150);

    startBulkProcessing(retryQueue, currentBulkOptions);
  });

  // Single Bulk Item AJAX Runner
  function runBulkItemUpscale(item, options, callback) {
    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_upscale_image',
        nonce: window.prodaiim_ajax.nonce,
        post_id: item.id,
        product_id: item.productId,
        texture: options.texture,
        scale: options.scale,
        replace: !options.safeMode,
        set_as_primary: item.role === 'primary' && options.setPrimary,
      },
      success: function (res) {
        if (res.success) {
          if (res.data.status === 'succeeded' && res.data.url) {
            callback(true, res.data);
          } else if (res.data.status === 'processing' && res.data.id) {
            pollBulkItemStatus(res.data.id, item, options, 0, callback);
          } else {
            callback(false, res.data || { message: i18n.req_failed || 'Unknown response' });
          }
        } else {
          // Automatic single retry on transient rate-limiting or server load
          var msg = res.data && res.data.message ? res.data.message : '';
          var isTransient = (res.data && res.data.code === 'rate_limited') || /rate limit|busy|timeout|temporarily/i.test(msg);
          if (isTransient && !item._retried) {
            item._retried = true;
            setTimeout(function () {
              runBulkItemUpscale(item, options, callback);
            }, 3000);
            return;
          }
          callback(false, res.data || { message: msg || i18n.req_failed || 'Request failed' });
        }
      },
      error: function (xhr, status) {
        if (!item._retried && (status === 'timeout' || xhr.status === 429 || xhr.status === 502 || xhr.status === 503 || xhr.status === 504)) {
          item._retried = true;
          setTimeout(function () {
            runBulkItemUpscale(item, options, callback);
          }, 3000);
          return;
        }
        callback(false, { message: i18n.req_failed || 'Network request failed' });
      },
    });
  }

  function pollBulkItemStatus(imageId, item, options, attempt, callback) {
    if (!isBulkProcessing) return;
    if (attempt >= MAX_POLL_ATTEMPTS) {
      callback(false, { message: i18n.timeout || 'Timeout waiting for image status' });
      return;
    }

    setTimeout(function () {
      if (!isBulkProcessing) return;

      $.ajax({
        url: window.prodaiim_ajax.ajax_url,
        type: 'POST',
        data: {
          action: 'prodaiim_check_status',
          nonce: window.prodaiim_ajax.nonce,
          image_id: imageId,
          post_id: item.id,
          product_id: item.productId,
          scale: options.scale,
          replace: !options.safeMode,
          set_as_primary: item.role === 'primary' && options.setPrimary,
        },
        success: function (res) {
          if (res.success) {
            if (res.data.status === 'succeeded') {
              callback(true, res.data);
            } else if (res.data.status === 'processing') {
              pollBulkItemStatus(imageId, item, options, attempt + 1, callback);
            } else {
              var failMsg = res.data && res.data.message ? res.data.message : (i18n.failed || 'Upscale failed');
              callback(false, { message: failMsg });
            }
          } else {
            var errMsg = res.data && res.data.message ? res.data.message : (i18n.check_fail || 'Status check failed');
            callback(false, { message: errMsg });
          }
        },
        error: function () {
          callback(false, { message: i18n.check_fail || 'Status check error' });
        },
      });
    }, 3000);
  }

  // Reload Page Button
  $(document).on('click', '.piu-bm-reload-btn', function (e) {
    e.preventDefault();
    window.location.reload();
  });

  /* =============================================
     Auto-Pilot Toggle in Settings
     ============================================= */
  $(document).on('change', '#prodaiim_autopilot_enabled', function () {
    var $sub = $('#piu-autopilot-subfields');
    if ($(this).is(':checked')) {
      $sub.slideDown(200).removeClass('is-disabled').addClass('is-active');
    } else {
      $sub.slideUp(200).removeClass('is-active').addClass('is-disabled');
    }
  });

  /* =============================================
     Catalog Image Audit Tool
     ============================================= */
  $(document).on('click', '#piu-run-audit-btn, .piu-scan-trigger-btn', function (e) {
    e.preventDefault();
    $('#piu-audit-placeholder').hide();
    $('#piu-audit-table-wrapper').hide();
    $('#piu-audit-all-good').hide();
    $('#piu-audit-counter').empty();
    $('#piu-audit-upscale-selected-btn').addClass('piu-hidden').hide();
    $('#piu-audit-loading').show();

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_catalog_audit',
        nonce: window.prodaiim_ajax.nonce,
        audit_limit: $('#piu-audit-limit-select').length ? $('#piu-audit-limit-select').val() : 150,
      },
      success: function (res) {
        $('#piu-audit-loading').hide();
        if (res.success && res.data) {
          var data = res.data;
          var productsLabel = (data.total_store_products && data.total_store_products > data.total_products)
            ? data.total_products + ' of ' + data.total_store_products
            : data.total_products;
          $('#piu-stat-products').text(productsLabel);
          $('#piu-stat-lowres').text(data.low_res_count);
          $('#piu-stat-highres').text(data.high_res_count);
          $('#piu-stat-upscaled').text(data.already_upscaled);

          if (data.products && data.products.length > 0) {
            var $tbody = $('#piu-audit-table-body').empty();
            var totalImages = 0;

            $.each(data.products, function (i, prod) {
              $.each(prod.low_res_images, function (j, img) {
                totalImages++;
                
                var filename = img.filename || img.url.split('/').pop() || 'image.jpg';
                var delta = img.width + 'x' + img.height + ' → 4K';

                var tr = '<tr style="border-bottom: 1px solid #e6e4df;" class="piu-audit-row">' +
                  '<td style="padding: 12px 10px; width: 36px; text-align: center; vertical-align: middle;">' +
                    '<input type="checkbox" class="piu-audit-product-cb" value="' + prod.id + '" data-image-id="' + img.id + '" checked style="margin: 0; cursor: pointer;" />' +
                  '</td>' +
                  '<td style="padding: 12px 10px; vertical-align: middle;">' +
                    '<img src="' + escapeHtml(img.url) + '" class="piu-audit-img-thumb" style="width: 48px; height: 48px; border-radius: 6px; object-fit: cover; border: 1px solid #e6e4df; background: #0b0b0c;" alt="" />' +
                  '</td>' +
                  '<td style="padding: 12px 10px; vertical-align: middle;">' +
                    '<strong style="font-size: 14px; color: #0f0f10; display: block; margin-bottom: 2px;">' + escapeHtml(filename) + '</strong>' +
                    '<div style="font-size: 11px; color: #5c5b57; font-variant-numeric: tabular-nums;">' + escapeHtml(prod.title) + ' (ID: ' + prod.id + ')</div>' +
                  '</td>' +
                  '<td style="padding: 12px 10px; vertical-align: middle;">' +
                    '<span style="background: #f7f6f3; color: #0f0f10; border: 1px solid #e6e4df; padding: 4px 8px; border-radius: 6px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-variant-numeric: tabular-nums; font-size: 11px;">' + escapeHtml(delta) + '</span>' +
                  '</td>' +
                  '<td style="padding: 12px 10px; text-align: right; vertical-align: middle; white-space: nowrap;">' +
                    '<button type="button" class="button button-small piu-audit-quick-upscale-btn" data-product-id="' + prod.id + '" data-image-id="' + img.id + '" style="margin-right: 6px;">Upscale</button>' +
                    '<a href="' + escapeHtml(prod.edit_url) + '" class="button button-small" style="font-weight: 500; background: #ffffff; border-color: #d6d3cd; color: #0f0f10;" target="_blank">Edit &rarr;</a>' +
                  '</td>' +
                '</tr>';
                $tbody.append(tr);
              });
            });

            $('#piu-audit-counter').text(totalImages + ' low-res ' + (totalImages === 1 ? 'image' : 'images') + ' found');
            $('#piu-audit-table-wrapper').fadeIn();
            updateAuditSelectedCount();
          } else {
            $('#piu-audit-counter').empty();
            $('#piu-audit-upscale-selected-btn').addClass('piu-hidden').hide();
            $('#piu-audit-all-good').fadeIn();
          }
        } else {
          alert(res.data && res.data.message ? res.data.message : 'Audit scan failed');
          $('#piu-audit-upscale-selected-btn').addClass('piu-hidden').hide();
          $('#piu-audit-placeholder').show();
        }
      },
      error: function () {
        $('#piu-audit-loading').hide();
        $('#piu-audit-upscale-selected-btn').addClass('piu-hidden').hide();
        $('#piu-audit-placeholder').show();
        alert('Failed to connect for catalog audit scan.');
      },
    });
  });

  /* =============================================
     Dual-Path Credit Limit & Pro Upgrade Modal
     ============================================= */
  function showCreditLimitModal(msg) {
    if ($('#piu-credit-modal-root').length) return;

    var basePricingUrl = (window.prodaiim_ajax && window.prodaiim_ajax.pricing_url) ?
      window.prodaiim_ajax.pricing_url :
      'https://www.productimageupscale.com/pricing?utm_source=woocommerce&utm_medium=plugin';
    var isShopifyBilling = !!(window.prodaiim_ajax && window.prodaiim_ajax.billing_provider === 'shopify');
    var starterUpgradeUrl = (window.prodaiim_ajax && window.prodaiim_ajax.upgrade_starter_url) ?
      window.prodaiim_ajax.upgrade_starter_url :
      basePricingUrl;
    var proUpgradeUrl = (window.prodaiim_ajax && window.prodaiim_ajax.upgrade_pro_url) ?
      window.prodaiim_ajax.upgrade_pro_url :
      ((window.prodaiim_ajax && window.prodaiim_ajax.upgrade_url) ? window.prodaiim_ajax.upgrade_url : basePricingUrl);
    var topup100Url = (window.prodaiim_ajax && window.prodaiim_ajax.upgrade_topup_100_url) ?
      window.prodaiim_ajax.upgrade_topup_100_url :
      basePricingUrl;
    var topup500Url = (window.prodaiim_ajax && window.prodaiim_ajax.upgrade_topup_500_url) ?
      window.prodaiim_ajax.upgrade_topup_500_url :
      basePricingUrl;

    var pricingBodyHtml = '';
    if (isShopifyBilling) {
      pricingBodyHtml =
        '<div style="background: #f7f6f3; border: 1px solid #e6e4df; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; font-size: 13px; color: #0f0f10;">' +
          'Billing for this connected account is managed directly inside your Shopify Admin.' +
        '</div>';
    } else {
      pricingBodyHtml =
          '<!-- Dual-Plan Upgrade Cards -->' +
          '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">' +

            '<!-- Starter Plan -->' +
            '<div style="background: #ffffff; border: 1px solid #e6e4df; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; justify-content: space-between;">' +
              '<div>' +
                '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">' +
                  '<strong style="font-size: 14px; color: #0f0f10;">Starter Plan</strong>' +
                '</div>' +
                '<div style="margin-bottom: 10px; font-variant-numeric: tabular-nums;">' +
                  '<span style="font-size: 20px; font-weight: 800; color: #0f0f10;">$9</span>' +
                  '<span style="font-size: 12px; font-weight: 500; color: #5c5b57;"> / month</span>' +
                '</div>' +
                '<ul style="margin: 0 0 14px; padding: 0; list-style: none; font-size: 11px; color: #0f0f10; display: flex; flex-direction: column; gap: 5px; font-variant-numeric: tabular-nums;">' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    '200 credits / mo' +
                  '</li>' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    '2x, 4x, 8x HD Upscale' +
                  '</li>' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    '500 MB Permanent Storage' +
                  '</li>' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    'Auto-Pilot Sync' +
                  '</li>' +
                '</ul>' +
              '</div>' +
              '<a href="' + escapeHtml(starterUpgradeUrl) + '" target="_blank" rel="noopener" class="button" style="display: block; width: 100%; box-sizing: border-box; text-align: center; background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600; padding: 6px 12px; font-size: 12px; text-decoration: none; border-radius: 8px; font-variant-numeric: tabular-nums;">' +
                'Get Starter ($9/mo) &rarr;' +
              '</a>' +
            '</div>' +

            '<!-- Pro Plan -->' +
            '<div style="background: #f7f6f3; border: 1.5px solid #111112; border-radius: 10px; padding: 14px 16px; display: flex; flex-direction: column; justify-content: space-between; position: relative;">' +
              '<div>' +
                '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">' +
                  '<strong style="font-size: 14px; color: #0f0f10;">Pro Plan</strong>' +
                  '<span style="background: #111112; color: #ffffff; font-size: 9px; font-weight: 700; padding: 2px 7px; border-radius: 999px; text-transform: uppercase;">Best Value</span>' +
                '</div>' +
                '<div style="margin-bottom: 10px; font-variant-numeric: tabular-nums;">' +
                  '<span style="font-size: 20px; font-weight: 800; color: #0f0f10;">$19</span>' +
                  '<span style="font-size: 12px; font-weight: 500; color: #5c5b57;"> / month</span>' +
                '</div>' +
                '<ul style="margin: 0 0 14px; padding: 0; list-style: none; font-size: 11px; color: #0f0f10; display: flex; flex-direction: column; gap: 5px; font-variant-numeric: tabular-nums;">' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    '2,000 credits / mo' +
                  '</li>' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    'Studio 4K (16 MP) Upscale' +
                  '</li>' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    '2 GB Permanent Storage' +
                  '</li>' +
                  '<li style="display: flex; align-items: center; gap: 5px;">' +
                    '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
                    'Batch Catalog Queue' +
                  '</li>' +
                '</ul>' +
              '</div>' +
              '<a href="' + escapeHtml(proUpgradeUrl) + '" target="_blank" rel="noopener" class="button button-primary" style="display: block; width: 100%; box-sizing: border-box; text-align: center; background: #111112; border-color: #111112; font-weight: 600; padding: 6px 12px; font-size: 12px; text-decoration: none; color: #ffffff; border-radius: 8px; font-variant-numeric: tabular-nums;">' +
                'Upgrade to Pro ($19/mo) &rarr;' +
              '</a>' +
            '</div>' +

          '</div>' +

          '<!-- Pay-As-You-Go Non-Expiring Credit Packs -->' +
          '<div style="background: #ffffff; border: 1px solid #e6e4df; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px;">' +
            '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">' +
              '<strong style="font-size: 12px; color: #0f0f10;">Or Buy Non-Expiring Credit Packs (One-Time)</strong>' +
              '<span style="font-size: 11px; color: #5c5b57;">Never expires across months</span>' +
            '</div>' +
            '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-variant-numeric: tabular-nums;">' +
              '<a href="' + escapeHtml(topup100Url) + '" target="_blank" rel="noopener" class="button" style="display: block; width: 100%; box-sizing: border-box; text-align: center; background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600; padding: 6px 10px; font-size: 12px; text-decoration: none; border-radius: 8px;">' +
                '100 Credits — $15 ($0.15/ea)' +
              '</a>' +
              '<a href="' + escapeHtml(topup500Url) + '" target="_blank" rel="noopener" class="button button-primary" style="display: block; width: 100%; box-sizing: border-box; text-align: center; background: #2563eb; border-color: #2563eb; color: #ffffff; font-weight: 600; padding: 6px 10px; font-size: 12px; text-decoration: none; border-radius: 8px;">' +
                '500 Credits — $35 (Save 53%)' +
              '</a>' +
            '</div>' +
          '</div>';
    }

    var modalHtml = '<div id="piu-credit-modal-root" class="piu-credit-modal-backdrop">' +
      '<div class="piu-credit-modal-dialog" style="max-width: 560px;">' +
        '<div class="piu-credit-modal-hd">' +
          '<button type="button" class="piu-credit-modal-close" id="piu-close-credit-modal">&times;</button>' +
          '<div style="display: flex; align-items: center; gap: 8px;">' +
            '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>' +
            '<h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f0f10;">Credit Limit Reached</h3>' +
          '</div>' +
          '<p style="margin: 6px 0 0; font-size: 13px; color: #5c5b57;">' +
            escapeHtml(msg || 'You have reached your image credit limit. Choose how to continue:') +
          '</p>' +
        '</div>' +

        '<div class="piu-credit-modal-bd">' +
          pricingBodyHtml +

          '<!-- Divider -->' +
          '<div style="display: flex; align-items: center; margin: 14px 0; color: #5c5b57; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em;">' +
            '<span style="flex: 1; height: 1px; background: #e6e4df;"></span>' +
            '<span style="padding: 0 10px;">or request evaluation credits</span>' +
            '<span style="flex: 1; height: 1px; background: #e6e4df;"></span>' +
          '</div>' +

          '<!-- Path 2: Evaluation Trial Request Form -->' +
          '<form id="piu-credit-form" style="background: #f7f6f3; border: 1px solid #e6e4df; border-radius: 10px; padding: 14px 16px;">' +
            '<div style="margin-bottom: 10px;">' +
              '<strong style="display: block; font-size: 13px; color: #0f0f10; margin-bottom: 3px;">Testing a Large Catalog?</strong>' +
              '<p style="margin: 0; font-size: 12px; color: #5c5b57;">Request free evaluation credits to test with your catalog before subscribing.</p>' +
            '</div>' +
            '<div style="margin-bottom: 10px;">' +
              '<label for="piu-credit-vol" style="font-size: 12px; font-weight: 600; color: #0f0f10; display: block; margin-bottom: 4px;">Monthly Image Volume Needed</label>' +
              '<select id="piu-credit-vol" name="image_volume" required style="width: 100%; font-size: 12px;">' +
                '<option value="50-100">50 – 100 images / month</option>' +
                '<option value="100-500" selected>100 – 500 images / month</option>' +
                '<option value="500-2000">500 – 2,000 images / month</option>' +
                '<option value="2000+">2,000+ high-volume catalog</option>' +
              '</select>' +
            '</div>' +
            '<div style="margin-bottom: 10px;">' +
              '<label for="piu-credit-types" style="font-size: 12px; font-weight: 600; color: #0f0f10; display: block; margin-bottom: 4px;">Product Types (e.g., Apparel, Shoes, Jewelry)</label>' +
              '<input type="text" id="piu-credit-types" name="product_types" placeholder="e.g. Handmade Leather Bags" style="width: 100%; font-size: 12px;" />' +
            '</div>' +
            '<div style="margin-bottom: 12px;">' +
              '<label for="piu-credit-feedback" style="font-size: 12px; font-weight: 600; color: #0f0f10; display: block; margin-bottom: 4px;">Store Notes or Catalog Size</label>' +
              '<textarea id="piu-credit-feedback" name="feedback" rows="2" placeholder="Tell us about your store and how many products you need to test..." required style="width: 100%; font-size: 12px;"></textarea>' +
            '</div>' +
            '<div style="display: flex; justify-content: flex-end; gap: 8px;">' +
              '<button type="button" class="button" id="piu-cancel-credit-modal" style="font-size: 12px; background: #ffffff; border-color: #d6d3cd; color: #0f0f10;">Cancel</button>' +
              '<button type="submit" class="button button-primary" style="font-size: 12px; font-weight: 600; background: #111112; border-color: #111112; color: #ffffff;">Request Evaluation Credits</button>' +
            '</div>' +
          '</form>' +

        '</div>' +
      '</div>' +
    '</div>';

    $('body').append(modalHtml);
  }

  $(document).on('click', '#piu-open-eval-modal', function (e) {
    e.preventDefault();
    showCreditLimitModal('Request free evaluation credits to test batch upscaling on your store catalog.');
  });

  $(document).on('click', '#piu-close-credit-modal, #piu-cancel-credit-modal', function (e) {
    e.preventDefault();
    $('#piu-credit-modal-root').remove();
  });

  $(document).on('submit', '#piu-credit-form', function (e) {
    e.preventDefault();
    var $form = $(this);
    var $submitBtn = $form.find('button[type="submit"]').prop('disabled', true).text('Submitting...');

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_request_credits',
        nonce: window.prodaiim_ajax.nonce,
        image_volume: $('#piu-credit-vol').val(),
        product_types: $('#piu-credit-types').val(),
        feedback: $('#piu-credit-feedback').val(),
      },
      success: function (res) {
        if (res.success) {
          $form.html('<div style="text-align: center; padding: 20px;">' +
            '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2" style="margin: 0 auto 12px;"><polyline points="20 6 9 17 4 12"/></svg>' +
            '<h4 style="margin: 0 0 8px; font-size: 16px; font-weight: 700; color: #065f46;">Request Received!</h4>' +
            '<p style="color: #047857; font-size: 13px; margin: 0 0 16px;">' + escapeHtml(res.data && res.data.message ? res.data.message : 'Thank you! We will review and upgrade your account.') + '</p>' +
            '<button type="button" class="button" id="piu-close-credit-modal">Close</button>' +
            '</div>');
        } else {
          alert(res.data && res.data.message ? res.data.message : 'Submission failed');
          $submitBtn.prop('disabled', false).text('Request Limit Increase');
        }
      },
      error: function () {
        alert('Could not submit request. Please try again later.');
        $submitBtn.prop('disabled', false).text('Request Limit Increase');
      },
    });
  });

  // Auto-run audit scan on page load if we are on the audit page
  if ($('#piu-audit-results-card').length && $('#piu-run-audit-btn').length) {
    // Small delay to allow UI to settle before triggering the ajax request
    setTimeout(function() {
      $('#piu-run-audit-btn').trigger('click');
    }, 100);
  }

  /* =============================================
     WebP Replace Mode Notice (Progressive Disclosure)
     ============================================= */
  function syncWebpReplaceNotice() {
    var $notice = $('#piu-webp-replace-notice');
    if (!$notice.length) return;
    var webpOn = $('#prodaiim_webp_output').is(':checked');
    var safeModeVal = $('input[name="prodaiim_safe_mode"]:checked').val();
    var isReplaceMode = (safeModeVal === '0' || safeModeVal === undefined);
    if (webpOn && isReplaceMode) {
      $notice.slideDown(150);
    } else {
      $notice.slideUp(150);
    }
  }

  $(document).on('change', '#prodaiim_webp_output, input[name="prodaiim_safe_mode"]', syncWebpReplaceNotice);

  /* =============================================
     Old Image Cleanup (Settings Page)
     ============================================= */
  function updateCleanupBadge(count) {
    var $badge = $('#piu-cleanup-count-badge');
    if (!$badge.length) return;
    $badge.text(count + ' Pending');
    if (count > 0) {
      $badge.css({ background: '#fffbeb', color: '#92400e', 'border-color': '#fde68a' });
    } else {
      $badge.css({ background: '#f7f6f3', color: '#5c5b57', 'border-color': '#e6e4df' });
    }
  }

  function showCleanupFeedback(message, isError) {
    var $fb = $('#piu-cleanup-feedback');
    if (!$fb.length) return;
    $fb.html(
      '<div class="piu-webp-notice ' + (isError ? 'piu-webp-notice-warn' : 'piu-webp-notice-success') + '">' +
        escapeHtml(message) +
      '</div>'
    ).slideDown(150);
  }

  $(document).on('click', '#piu-rescan-cleanup-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    if ($btn.prop('disabled')) return;

    $btn.prop('disabled', true);
    $btn.find('span').text(i18n.rescanning_links || 'Re-scanning...');
    $('#piu-cleanup-feedback').hide().empty();

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_rescan_cleanup',
        nonce: window.prodaiim_ajax.nonce,
      },
      success: function (res) {
        $btn.prop('disabled', false);
        $btn.find('span').text(i18n.rescan_links || 'Re-Scan Links');
        if (res && res.success && res.data) {
          $('#piu-cleanup-list-container').html(res.data.html || '');
          updateCleanupBadge(typeof res.data.count === 'number' ? res.data.count : 0);
          showCleanupFeedback('Reference scan completed.', false);
        } else {
          showCleanupFeedback((res && res.data && res.data.message) ? res.data.message : (i18n.req_failed || 'Request failed'), true);
        }
      },
      error: function () {
        $btn.prop('disabled', false);
        $btn.find('span').text(i18n.rescan_links || 'Re-Scan Links');
        showCleanupFeedback(i18n.req_failed || 'Request failed', true);
      },
    });
  });

  $(document).on('click', '.piu-cleanup-remove-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    if ($btn.prop('disabled')) return;

    var oldId = parseInt($btn.data('old-id'), 10);
    if (!oldId) return;

    if (!window.confirm(i18n.confirm_remove_old || 'Permanently delete this old image and its backup from the Media Library?')) {
      return;
    }

    $btn.prop('disabled', true).text(i18n.removing_old_image || 'Removing...');
    $('#piu-cleanup-feedback').hide().empty();

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_remove_old_image',
        nonce: window.prodaiim_ajax.nonce,
        old_attach_id: oldId,
      },
      success: function (res) {
        if (res && res.success && res.data) {
          $('#piu-cleanup-list-container').html(res.data.html || '');
          updateCleanupBadge(typeof res.data.count === 'number' ? res.data.count : 0);
          showCleanupFeedback(res.data.message || 'Old image deleted safely.', false);
        } else {
          $btn.prop('disabled', false).text(i18n.remove_old_image || 'Remove Old Image');
          if (res && res.data && res.data.html) {
            $('#piu-cleanup-list-container').html(res.data.html);
          }
          if (res && res.data && typeof res.data.count === 'number') {
            updateCleanupBadge(res.data.count);
          }
          showCleanupFeedback((res && res.data && res.data.message) ? res.data.message : (i18n.req_failed || 'Request failed'), true);
        }
      },
      error: function () {
        $btn.prop('disabled', false).text(i18n.remove_old_image || 'Remove Old Image');
        showCleanupFeedback(i18n.req_failed || 'Request failed', true);
      },
    });
  });

  $(document).on('click', '.piu-cleanup-copy-url', function (e) {
    e.preventDefault();
    var $btn = $(this);
    var url = $btn.data('url');
    if (!url) return;

    var origText = $btn.text();
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(function () {
        $btn.text(i18n.copied || 'Copied!');
        setTimeout(function () { $btn.text(origText); }, 1500);
      });
    } else {
      var $temp = $('<input type="text">').val(url).appendTo('body').select();
      document.execCommand('copy');
      $temp.remove();
      $btn.text(i18n.copied || 'Copied!');
      setTimeout(function () { $btn.text(origText); }, 1500);
    }
  });

  /* =============================================
     1-Click Restore Original (from _prodaiim_original_file backup)
     ============================================= */
  $(document).on('click', '.piu-restore-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    if ($btn.prop('disabled')) return;

    var $wrapper = $btn.closest('.piu-action-wrapper');
    var $card = $btn.closest('.piu-image-card');
    var postId = parseInt($wrapper.data('id') || ($card.length ? $card.data('id') : 0), 10);
    var productId = parseInt($wrapper.data('product-id') || 0, 10);
    if (!postId) return;

    $btn.prop('disabled', true).text(i18n.restoring || 'Restoring...');
    var $feedback = $wrapper.find('.piu-feedback');
    if ($feedback.length) {
      $feedback.empty();
    }

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_restore_original',
        nonce: window.prodaiim_ajax.nonce,
        post_id: postId,
        product_id: productId,
      },
      success: function (res) {
        if (res && res.success && res.data) {
          var d = res.data;
          if ($card.length) {
            $card.find('.piu-status-done').remove();
            if (d.is_low_res) {
              $card.find('.piu-card-badges').html('<span class="piu-status-pill piu-status-warn"><span>Low Res</span></span>');
            }
            if (d.thumb_src) {
              $card.find('.piu-preview-img').attr('src', d.thumb_src).removeAttr('srcset');
              if ($card.hasClass('piu-card-primary') && $('#set-post-thumbnail img').length) {
                $('#set-post-thumbnail img').attr('src', d.thumb_src).removeAttr('srcset');
              }
            }
            if (d.src) {
              $card.find('.piu-preview-link').attr('href', d.src);
            }
            if (d.width && d.height) {
              $card.find('.piu-dim-val').text(d.width + ' × ' + d.height + ' px');
            }
            if (d.filesize) {
              $card.find('.piu-size-val').text(d.filesize);
            }
            $btn.closest('.piu-restore-row').remove();
            if ($feedback.length) {
              $feedback.html('<span style="color:#059669; font-size:12px;">' + escapeHtml(d.message || i18n.restored_msg || 'Original image restored.') + '</span>');
            }
          } else {
            $btn.closest('.piu-restore-row').remove();
            $wrapper.find('.piu-status-done').replaceWith(
              '<div class="piu-status-pill" style="background:#f7f6f3; color:#0f0f10; border:1px solid #e6e4df;">' +
                '<span>' + escapeHtml(d.message || i18n.restored_msg || 'Original image restored.') + '</span>' +
              '</div>'
            );
            setTimeout(function () {
              window.location.reload();
            }, 600);
          }
        } else {
          $btn.prop('disabled', false).text(i18n.restore_original || 'Restore Original');
          var errMsg = (res && res.data && res.data.message) ? res.data.message : (i18n.req_failed || 'Request failed');
          if ($feedback.length) {
            $feedback.html('<span class="piu-text-danger">' + escapeHtml(errMsg) + '</span>');
          } else {
            alert(errMsg);
          }
        }
      },
      error: function () {
        $btn.prop('disabled', false).text(i18n.restore_original || 'Restore Original');
        if ($feedback.length) {
          $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.req_failed || 'Request failed') + '</span>');
        }
      },
    });
  });

  /* =============================================
     Non-Destructive Background Queue Pause / Resume
     ============================================= */
  $(document).on('click', '.piu-toggle-queue-pause-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    if ($btn.prop('disabled')) return;
    var mode = $btn.attr('data-action') === 'pause' ? 'pause' : 'resume';

    $btn.prop('disabled', true);
    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_toggle_queue_pause',
        nonce: window.prodaiim_ajax.nonce,
        mode: mode,
      },
      success: function (res) {
        $btn.prop('disabled', false);
        if (res && res.success) {
          var isPaused = !!(res.data && res.data.paused);
          var $notice = $btn.closest('.piu-credit-exhausted-notice');
          if ($notice.length && !isPaused) {
            $notice.fadeOut(200, function () { $(this).remove(); });
            return;
          }
          var $card = $('#piu-queue-status-card');
          if ($card.length) {
            $card.css({
              background: isPaused ? '#fffbeb' : '#f7f6f3',
              borderColor: isPaused ? '#fde68a' : '#e6e4df',
            });
            $btn.attr('data-action', isPaused ? 'resume' : 'pause')
                .text(isPaused ? (i18n.resume_queue || 'Resume Queue') : (i18n.pause_queue || 'Pause Queue'));
            window.location.reload();
          }
        } else {
          alert((res && res.data && res.data.message) ? res.data.message : (i18n.req_failed || 'Request failed'));
        }
      },
      error: function () {
        $btn.prop('disabled', false);
        alert(i18n.req_failed || 'Request failed');
      },
    });
  });

});
