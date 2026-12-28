(() => {
  const radios = [...document.querySelectorAll('input[name="valor_escolhido"]')];
  const free = document.getElementById('valorLivre');
  const offerMinimum = Number(free?.dataset.offerMinimum || 0);
  const amountError = document.getElementById('offerAmountError');
  const total = document.getElementById('summaryTotal');
  const methods = [...document.querySelectorAll('input[name="formaPagamento"]')];
  const cardFields = document.getElementById('cardFields');
  const pixMessage = document.getElementById('pixMessage');
  const boletoMessage = document.getElementById('boletoMessage');
  const pagbankBoletoAddress =
    document.getElementById('pagbankBoletoAddress');
  const recurringOffer =
    document.getElementById('recurringOffer');
  const cardInstallments =
    document.getElementById('cardInstallments');
  const installmentAvailability =
    document.getElementById(
      'installmentAvailability'
    );

  const money = v =>
    new Intl.NumberFormat('pt-BR', {
      style: 'currency',
      currency: 'BRL'
    }).format(v || 0);

  function offerValue(text) {
    if (/^[1-9]\d{0,2}(?:\.\d{3}){1,2},\d{1,2}$/.test(text)) {
      text = text.replace(/\./g, '');
    }
    if (!/^\d{1,8}(?:[,.]\d{1,2})?$/.test(text)) return NaN;
    return Number(text.replace(',', '.'));
  }

  function currentAmount() {
    if (free && free.value.trim() !== '') {
      if (offerMinimum) return offerValue(free.value.trim());
      return (
        parseFloat(
          free.value
            .replace(/\./g, '')
            .replace(',', '.')
        ) || 0
      );
    }

    const selected =
      radios.find(item => item.checked);

    return selected
      ? parseFloat(selected.value)
      : (offerMinimum ? 0 : Number(window.offerMin || 0));
  }

  function installmentLimitForValue(value) {
    const rounded =
      Math.round(
        Math.max(0, Number(value) || 0)
        * 100
      ) / 100;

    if (rounded <= 15) {
      return 1;
    }

    if (rounded <= 100) {
      return 5;
    }

    return 12;
  }

  function updateInstallments(value) {
    if (!cardInstallments) {
      return;
    }

    const configured = Math.max(
      1,
      Math.min(
        12,
        parseInt(
          window.checkoutConfiguredMaxInstallments,
          10
        ) || 1
      )
    );

    const recurring =
      recurringOffer?.checked === true;

    let allowed = Math.min(
      configured,
      installmentLimitForValue(value)
    );

    if (recurring) {
      allowed = 1;
    }

    const previous = Math.max(
      1,
      parseInt(
        cardInstallments.value,
        10
      ) || 1
    );

    cardInstallments.innerHTML = '';

    for (let i = 1; i <= allowed; i += 1) {
      const option =
        document.createElement('option');

      option.value = String(i);
      option.textContent = `${i}x`;

      cardInstallments.appendChild(option);
    }

    cardInstallments.value = String(
      Math.min(
        previous,
        allowed
      )
    );

    cardInstallments.disabled =
      recurring;

    if (installmentAvailability) {
      if (recurring) {
        installmentAvailability.textContent =
          'Contribuições mensais recorrentes são cobradas em 1x a cada mês.';
      } else if (allowed === 1) {
        installmentAvailability.textContent =
          `Para ${money(value)}, o pagamento no cartão está disponível em 1x.`;
      } else {
        installmentAvailability.textContent =
          `Para ${money(value)}, o pagamento no cartão está disponível em até ${allowed}x.`;
      }
    }
  }

  function updateAmount() {
    const value = currentAmount();
    if (offerMinimum && free) {
      const selected = radios.some(item => item.checked);
      const typed = free.value.trim() !== '';
      free.required = !selected;
      let error = '';
      if (typed && !Number.isFinite(value)) {
        error = 'Use um valor em reais com até duas casas decimais, como 5,50.';
      } else if (typed && value < offerMinimum) {
        error = 'O valor mínimo desta oferta é ' + money(offerMinimum) + '.';
      } else if (!selected && !typed && free.value !== '') {
        error = 'Digite ou selecione um valor para a oferta.';
      }
      free.setCustomValidity(error);
      free.setAttribute('aria-invalid', error ? 'true' : 'false');
      if (amountError) {
        amountError.textContent = error;
        amountError.hidden = !error;
      }
    }

    if (total) {
      total.textContent = money(value);
    }
    const monthly = document.getElementById('pixAutoValor');
    if (monthly) {
      monthly.textContent = money(value);
      const consent = document.getElementById('pixAutoConsent');
      if (consent) consent.checked = false;
    }

    updateInstallments(value || 0);
  }

  radios.forEach(radio => {
    radio.addEventListener('change', () => {
      if (free) {
        free.value = '';
      }

      updateAmount();
    });
  });

  if (free) {
    free.addEventListener('input', () => {
      if (free.value.trim() !== '') {
        radios.forEach(radio => {
          radio.checked = false;
        });
      }

      updateAmount();
    });
  }

  function updatePaymentMethod() {
    const selected = methods.find(item => item.checked);
    const isCard = selected?.value === 'Cartao';
    const isPix = selected?.value === 'PIX';
    const isBoleto = selected?.value === 'Boleto';
    const auto = selected?.value === 'PixAutomatico';
    const sicredi = auto || (isBoleto && window.checkoutBoletoProvider === 'Sicredi');
    document.getElementById('defaultNotice')?.classList.toggle('hidden', sicredi);
    document.getElementById('sicrediNotice')?.classList.toggle('hidden', !sicredi);
    document.getElementById('pixAutoInfo')?.classList.toggle('hidden', !auto);
    const consent = document.getElementById('pixAutoConsent');
    const label = document.getElementById('offerSubmitLabel');
    if (consent) {
      consent.disabled = !auto;
      consent.required = auto;
      if (!auto) consent.checked = false;
    }
    if (label) label.textContent = auto ? 'Gerar autorização' : 'Pagar agora';

    cardFields?.classList.toggle('hidden', !isCard);
    pixMessage?.classList.toggle('hidden', !isPix);
    boletoMessage?.classList.toggle('hidden', !isBoleto);

    const showPagBankBoletoAddress =
      isBoleto
      && window.checkoutBoletoRequiresAddress === true;

    pagbankBoletoAddress?.classList.toggle(
      'hidden',
      !showPagBankBoletoAddress
    );

    pagbankBoletoAddress
      ?.querySelectorAll('input,select')
      .forEach(field => {
        field.required =
          showPagBankBoletoAddress
          && field.name !== 'pagbank_complemento';
      });

    cardFields
      ?.querySelectorAll('input,select')
      .forEach(field => {
        if (field.type === 'hidden') {
          field.required = false;
          return;
        }

        const pagBankCard =
          window.checkoutCardProvider === 'PagBank';

        const optionalForPagBank =
          pagBankCard
          && [
            'holder_cep',
            'holder_numero',
            'holder_complemento'
          ].includes(field.name);

        field.required =
          isCard
          && field.name !== 'holder_complemento'
          && !optionalForPagBank;
      });
  }

  methods.forEach(method => {
    method.addEventListener(
      'change',
      updatePaymentMethod
    );
  });

  function updateRecurring() {
    if (!recurringOffer) {
      return;
    }

    updateInstallments(
      currentAmount()
    );
  }

  recurringOffer?.addEventListener(
    'change',
    updateRecurring
  );

  updateRecurring();
  updatePaymentMethod();
  updateAmount();
})();
