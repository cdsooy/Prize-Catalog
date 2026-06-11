jQuery(function ($) {
  const CART_KEY = 'psc_cart';
  const WALLET_KEY = 'psc_wallet';

  window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
      window.location.reload();
    }
  });

  function renderCart() {
    const cart = getCart();
    const wallet = getWallet();

    const $wrap = $('.psc-cart .psc-cart-items');
    if ($wrap.length) {
      if (!cart.length) {
        $wrap.html('<p>Your cart is empty.</p>');
      } else {
        let html = '<table class="psc-cart-table"><thead><tr><th>Item</th><th>Variation</th><th>Qty</th><th>$</th><th></th></tr></thead><tbody>';
        let total = 0;
        cart.forEach(it => {
          const line = (parseFloat(it.value || 0) * parseInt(it.qty || 1));
          total += line;
          const title = it.title ? it.title : `#${it.id}`;
          const variation = it.variation ? ` (${escapeHtml(it.variation)})` : '';
          html += `<tr>
            <td>${escapeHtml(title)}${variation}</td>
            <td>${it.variation ? escapeHtml(it.variation) : '—'}</td>
            <td>${it.qty}</td>
            <td>${line.toFixed(2)}</td>
            <td><button class="psc-remove" data-id="${it.id}" data-variation="${escapeHtml(it.variation || '')}" aria-label="Remove item" title="Remove item"><img src="${escapeHtml(PSC.trash_icon || '')}" alt="" aria-hidden="true"><span class="psc-sr-only">Remove</span></button></td>
          </tr>`;
        });
        html += `</tbody><tfoot><tr><td colspan="3" style="text-align:right">Total</td><td>${total.toFixed(2)}</td><td></td></tr></tfoot></table>`;
        $wrap.html(html);
      }
    }

    const $wallet = $('.psc-cart .psc-wallet');
    if ($wallet.length) {
      let wHtml = '';
      if (wallet.balance) {
        const companyName = wallet.assigned && wallet.assigned.company_name ? wallet.assigned.company_name : '';
        if (companyName) {
          wHtml += `<p class="psc-congratulations"><strong>Congratulations ${escapeHtml(companyName)}!</strong></p>`;
        }
        wHtml += `<p><strong>Dollars Earned:</strong> $${parseFloat(wallet.balance).toFixed(2)}</p>`;
        if (wallet.catalog_id) {
          wHtml += `<p><em>Code valid for catalog #${wallet.catalog_id}.</em></p>`;
        }
        if (wallet.max_items > 0) {
          const cartQty = cart.reduce((sum, it) => sum + parseInt(it.qty || 0, 10), 0);
          wHtml += `<p><strong>Item Limit:</strong> ${cartQty} / ${wallet.max_items} item(s)</p>`;
        }
      } else {
        wHtml += `<p>Apply a redemption code to proceed.</p>`;
      }
      $wallet.html(wHtml);
    }

    const $form = $('.psc-checkout');
    if ($form.length) {
      const hasWalletCode = !!wallet.code_id;
      const hasFirearm = cart.some(function (it) {
        return !!(it.firearm || it.is_firearm);
      });
      const hideShipping = !!wallet.hide_shipping && !hasFirearm;
      const $shippingFields = $form.find('.psc-shipping-fields');
      const $firearmNote = $form.find('.psc-firearm-contact-note');
      const $shippingControls = $shippingFields.find('input, textarea');
      const $contactFields = $form.find('.psc-contact-fields');
      const $contactControls = $contactFields.find('input, select, textarea');
      const $branchFields = $form.find('.psc-branch-fields');
      const $branchControls = $branchFields.find('input, select, textarea');
      const $placeOrder = $form.find('.psc-place-order');

      $shippingControls.each(function () {
        const $control = $(this);
        if ($control.data('psc-required') === undefined) {
          $control.data('psc-required', $control.prop('required'));
        }
      });

      $branchControls.each(function () {
        const $control = $(this);
        if ($control.data('psc-required') === undefined) {
          $control.data('psc-required', $control.prop('required'));
        }
      });

      if (!hasWalletCode) {
        $shippingFields.hide();
        $firearmNote.hide();
        $contactFields.hide();
        $branchFields.hide();
        $placeOrder.hide();
        $shippingControls.add($contactControls).add($branchControls).prop('required', false).prop('disabled', true);
        return;
      }

      $branchFields.show();
      $placeOrder.show();
      $branchControls.prop('disabled', false).each(function () {
        const $control = $(this);
        $control.prop('required', !!$control.data('psc-required'));
      });

      if (hideShipping) {
        $shippingFields.hide();
        $firearmNote.hide();
        $shippingControls.prop('required', false).prop('disabled', true);
        $contactFields.show();
        $contactControls.prop('disabled', false).each(function () {
          const $control = $(this);
          if ($control.data('psc-required') === undefined) {
            $control.data('psc-required', $control.prop('required'));
          }
          $control.prop('required', !!$control.data('psc-required'));
        });
      } else {
        $shippingFields.show();
        $firearmNote.toggle(hasFirearm);
        $shippingControls.prop('disabled', false).each(function () {
          const $control = $(this);
          $control.prop('required', !!$control.data('psc-required'));
        });
        $contactFields.hide();
        $contactControls.prop('required', false).prop('disabled', true);
      }

      $form.find('input, textarea')
        .prop('readonly', false)
        .removeAttr('readonly')
        .removeClass('psc-readonly');

      const $branch = $form.find('[name="preferred_branch"]');
      if ($branch.length) {
        if (wallet.branches && wallet.branches.length) {
          const currentBranch = $branch.val();
          let html = '<option value="">— Select Preferred Branch —</option>';
          wallet.branches.forEach(function(b){
            html += '<option value="' + escapeHtml(b) + '">' + escapeHtml(b) + '</option>';
          });
          $branch.html(html).prop('disabled', false);
          if (currentBranch) {
            $branch.val(currentBranch);
          } else if (wallet.assigned && wallet.assigned.preferred_branch) {
            $branch.val(wallet.assigned.preferred_branch);
          }
        } else {
          $branch.html('<option value="">— No branches available —</option>').prop('disabled', true);
        }
      }

      const walletCode = wallet.code || '';
      const prefilledCode = $form.data('psc-prefilled-code') || '';
      if (wallet.assigned && walletCode !== prefilledCode) {
        Object.entries(wallet.assigned).forEach(([k,v]) => {
          const $f = hideShipping
            ? $contactFields.find(`[name="${k}"]`)
            : $shippingFields.find(`[name="${k}"]`);
          if ($f.length && !$f.val()) {
            $f.val(v || '');
          }
        });
        $form.data('psc-prefilled-code', walletCode);
      }
    }
  }

  $(document).on('click', '.psc-add-to-cart', function () {
    const prizeId = parseInt($(this).data('id'), 10);
    const $prize = $(this).closest('.psc-prize');
    const $variationSelect = $prize.find('.psc-variation-select');

    let variation = '';
    if ($variationSelect.length) {
      variation = $variationSelect.val();
      if (!variation) {
        alert('Please select an option before adding to cart.');
        return;
      }
    }

    $.post(PSC.ajax, {
      action: 'psc_add_to_cart',
      nonce: PSC.nonce,
      prize_id: prizeId,
      variation: variation
    }, function (res) {
      if (res.success) {
        setCart(res.data.cart);
      } else {
        alert(res?.data?.message || 'Failed to add to cart.');
      }
      renderCart();
    }).fail(() => {
      addToCartLocal(prizeId, variation);
      renderCart();
    });
  });

  $(document).on('click', '.psc-remove', function () {
    const prizeId = parseInt($(this).data('id'), 10);
    const variation = $(this).data('variation') || '';

    $.post(PSC.ajax, {
      action: 'psc_remove_from_cart',
      nonce: PSC.nonce,
      prize_id: prizeId,
      variation: variation
    }, function (res) {
      if (res.success) {
        setCart(res.data.cart);
      } else {
        alert(res?.data?.message || 'Failed to remove item.');
      }
      renderCart();
    }).fail(() => {
      removeFromCartLocal(prizeId, variation);
      renderCart();
    });
  });

  $(document).on('submit', '.psc-redeem-form', function (e) {
    e.preventDefault();
    const code = $(this).find('[name="code"]').val().trim();
    $.post(PSC.ajax, { action: 'psc_redeem_code', nonce: PSC.nonce, code }, function (res) {
      if (res.success) {
        setWallet(res.data.wallet);
        $('.psc-redeem-status').text(res.data.message);
      } else {
        $('.psc-redeem-status').text(res.data.message || 'Failed to apply code.');
      }
      renderCart();
    }).fail(() => {
      alert('Network error. Cannot validate code.');
    });
  });

  $(document).on('submit', '.psc-checkout', function (e) {
    e.preventDefault();
    const $checkout = $(this);
    const data = $checkout.serializeArray().reduce((acc, x) => (acc[x.name] = x.value, acc), {});
    const localCart = getCart();
    $.post(PSC.ajax, { action: 'psc_sync_cart', nonce: PSC.nonce, cart: JSON.stringify(localCart) }, function () {
      $.post(PSC.ajax, { action: 'psc_place_order', nonce: PSC.nonce, ...data }, function (res) {
        if (res.success) {
          alert('Order placed! #' + res.data.order_id);
          prepareNextOrder($checkout);
        } else {
          alert(res.data.message || 'Failed to place order.');
        }
        renderCart();
      }).fail(() => { alert('Network error. Please try again.'); });
    }).fail(() => {
      $.post(PSC.ajax, { action: 'psc_place_order', nonce: PSC.nonce, ...data }, function (res) {
        if (res.success) {
          alert('Order placed! #' + res.data.order_id);
          prepareNextOrder($checkout);
        } else {
          alert(res.data.message || 'Failed to place order.');
        }
        renderCart();
      }).fail(() => { alert('Network error. Please try again.'); });
    });
  });

  function getCart() { try { return JSON.parse(localStorage.getItem(CART_KEY) || '[]'); } catch(e){ return []; } }
  function setCart(cart) { localStorage.setItem(CART_KEY, JSON.stringify(cart)); }

  function addToCartLocal(id, variation) {
    const cart = getCart();
    const wallet = getWallet();

    if (wallet.max_items > 0) {
      const totalQty = cart.reduce((sum, it) => sum + parseInt(it.qty || 0, 10), 0);
      if (totalQty >= wallet.max_items) {
        alert('This catalog limits orders to ' + wallet.max_items + ' item(s) total.');
        return;
      }
    }

    const f = cart.find(i => parseInt(i.id, 10) === parseInt(id, 10) && (i.variation || '') === (variation || ''));
    if (f) {
      if (wallet.max_items > 0 && f.qty >= wallet.max_items) {
        alert('You may only order ' + wallet.max_items + ' item(s) total from this catalog.');
        return;
      }
      f.qty += 1;
    } else {
      cart.push({id: id, qty: 1, value: 0, variation: variation || '', firearm: 0});
    }
    setCart(cart);
  }

  function removeFromCartLocal(id, variation) {
    setCart(getCart().filter(i => !(parseInt(i.id, 10) === parseInt(id, 10) && (i.variation || '') === (variation || ''))));
  }
  function clearCart() { setCart([]); }

  function getWallet() { try { return JSON.parse(localStorage.getItem(WALLET_KEY) || '{}'); } catch(e){ return {}; } }
  function setWallet(wallet) { localStorage.setItem(WALLET_KEY, JSON.stringify(wallet)); }
  function clearWallet() { setWallet({}); }

  function prepareNextOrder($checkout) {
    clearCart();
    clearWallet();
    try {
      sessionStorage.setItem('psc_order_completed_at', String(Date.now()));
    } catch (e) {}

    if ($checkout && $checkout.length) {
      $checkout[0].reset();
      $checkout.removeData('psc-prefilled-code');
      $checkout.find('input, textarea, select')
        .prop('readonly', false)
        .removeAttr('readonly')
        .removeClass('psc-readonly');
      $checkout.find('.psc-shipping-fields, .psc-contact-fields, .psc-branch-fields, .psc-place-order').hide();
      $checkout.find('.psc-shipping-fields input, .psc-shipping-fields textarea, .psc-contact-fields input, .psc-contact-fields textarea, .psc-branch-fields input, .psc-branch-fields select, .psc-branch-fields textarea')
        .prop('disabled', true)
        .prop('required', false)
        .val('');
    }

    $('.psc-redeem-form').each(function () {
      this.reset();
    });
    $('.psc-redeem-status').text('Ready for the next redemption code.');
    $('.psc-variation-select').val('');
    renderCart();
  }

  function escapeHtml(str) {
    return String(str).replace(/[&<>"'`=\/]/g, s => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;', "'":'&#x27;','/':'&#x2F;','`':'&#x60;','=':'&#x3D;'
    }[s]));
  }

  renderCart();
});
