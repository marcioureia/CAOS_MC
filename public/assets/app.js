(() => {
  const forms = document.querySelectorAll('form[data-confirm]');
  forms.forEach((form) => {
    form.addEventListener('submit', (e) => {
      const label = form.getAttribute('data-confirm') || 'Confirmar';
      if (!window.confirm(`${label}?`)) {
        e.preventDefault();
      }
    });
  });

  const root = document.documentElement;
  const storageKey = 'sidebarCollapsed';
  const applyState = (collapsed) => {
    if (collapsed) {
      root.setAttribute('data-sidebar', 'collapsed');
      return;
    }
    root.removeAttribute('data-sidebar');
  };

  applyState(window.localStorage.getItem(storageKey) === '1');
  const toggle = document.getElementById('sidebarToggle');
  if (toggle) {
    toggle.addEventListener('click', () => {
      const collapsed = root.getAttribute('data-sidebar') === 'collapsed';
      const next = !collapsed;
      window.localStorage.setItem(storageKey, next ? '1' : '0');
      applyState(next);
    });
  }

  const digitsOnly = (value) => String(value || '').replace(/\D+/g, '');

  const cpfIsValid = (cpf) => {
    const d = digitsOnly(cpf);
    if (d.length !== 11) return false;
    if (/^(\d)\1{10}$/.test(d)) return false;
    let sum = 0;
    for (let i = 0, w = 10; i < 9; i += 1, w -= 1) sum += Number(d[i]) * w;
    let dv = 11 - (sum % 11);
    dv = dv >= 10 ? 0 : dv;
    if (dv !== Number(d[9])) return false;
    sum = 0;
    for (let i = 0, w = 11; i < 10; i += 1, w -= 1) sum += Number(d[i]) * w;
    dv = 11 - (sum % 11);
    dv = dv >= 10 ? 0 : dv;
    return dv === Number(d[10]);
  };

  const cnpjIsValid = (cnpj) => {
    const d = digitsOnly(cnpj);
    if (d.length !== 14) return false;
    if (/^(\d)\1{13}$/.test(d)) return false;
    const w1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const w2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    let sum = 0;
    for (let i = 0; i < 12; i += 1) sum += Number(d[i]) * w1[i];
    let dv = sum % 11;
    dv = dv < 2 ? 0 : 11 - dv;
    if (dv !== Number(d[12])) return false;
    sum = 0;
    for (let i = 0; i < 13; i += 1) sum += Number(d[i]) * w2[i];
    dv = sum % 11;
    dv = dv < 2 ? 0 : 11 - dv;
    return dv === Number(d[13]);
  };

  const formatCpfCnpj = (value) => {
    const d = digitsOnly(value);
    if (d.length <= 11) {
      const a = d.slice(0, 11);
      return a
        .replace(/^(\d{3})(\d)/, '$1.$2')
        .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
        .replace(/\.(\d{3})(\d)/, '.$1-$2');
    }
    const b = d.slice(0, 14);
    return b
      .replace(/^(\d{2})(\d)/, '$1.$2')
      .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
      .replace(/\.(\d{3})(\d)/, '.$1/$2')
      .replace(/(\d{4})(\d)/, '$1-$2');
  };

  const cpfCnpjInput = document.getElementById('cpfCnpj');
  if (cpfCnpjInput) {
    cpfCnpjInput.addEventListener('input', () => {
      const before = cpfCnpjInput.value;
      const after = formatCpfCnpj(before);
      if (after !== before) cpfCnpjInput.value = after;
      cpfCnpjInput.setCustomValidity('');
    });
    cpfCnpjInput.addEventListener('blur', () => {
      const d = digitsOnly(cpfCnpjInput.value);
      if (d.length === 0) {
        cpfCnpjInput.setCustomValidity('');
        return;
      }
      if (d.length === 11 && cpfIsValid(d)) {
        cpfCnpjInput.setCustomValidity('');
        return;
      }
      if (d.length === 14 && cnpjIsValid(d)) {
        cpfCnpjInput.setCustomValidity('');
        return;
      }
      cpfCnpjInput.setCustomValidity('CPF/CNPJ inválido');
      cpfCnpjInput.reportValidity();
    });
  }

  const formatCep = (value) => {
    const d = digitsOnly(value).slice(0, 8);
    if (d.length <= 5) return d;
    return `${d.slice(0, 5)}-${d.slice(5)}`;
  };

  const buildEndereco = () => {
    const logradouro = document.getElementById('logradouro');
    const numero = document.getElementById('numero');
    const complemento = document.getElementById('complemento');
    const bairro = document.getElementById('bairro');
    const cidade = document.getElementById('cidade');
    const uf = document.getElementById('uf');
    const cep = document.getElementById('cep');
    const endereco = document.getElementById('endereco');
    if (!logradouro || !numero || !bairro || !cidade || !uf || !cep || !endereco) return;
    const cepDigits = digitsOnly(cep.value);
    const parts = [];
    let line = String(logradouro.value || '').trim();
    const num = String(numero.value || '').trim();
    if (line && num) line = `${line}, ${num}`;
    else if (num) line = num;
    const comp = String(complemento ? complemento.value : '').trim();
    if (comp) line = `${line}${line ? ' ' : ''}${comp}`;
    if (line) parts.push(line);
    const b = String(bairro.value || '').trim();
    if (b) parts.push(b);
    let cityUf = String(cidade.value || '').trim();
    const u = String(uf.value || '').trim().toUpperCase();
    if (u) cityUf = `${cityUf}${cityUf ? '/' : ''}${u}`;
    if (cityUf) parts.push(cityUf);
    if (cepDigits.length === 8) parts.push(`CEP ${cepDigits.slice(0, 5)}-${cepDigits.slice(5)}`);
    endereco.value = parts.join(' - ');
  };

  const cepInput = document.getElementById('cep');
  if (cepInput) {
    const syncCep = () => {
      const before = cepInput.value;
      const after = formatCep(before);
      if (after !== before) cepInput.value = after;
    };
    cepInput.addEventListener('input', () => {
      syncCep();
      buildEndereco();
    });
    cepInput.addEventListener('blur', async () => {
      syncCep();
      const d = digitsOnly(cepInput.value);
      if (d.length === 0) return;
      if (d.length !== 8) {
        cepInput.setCustomValidity('CEP inválido');
        cepInput.reportValidity();
        return;
      }
      cepInput.setCustomValidity('');
      try {
        const res = await fetch(`https://viacep.com.br/ws/${d}/json/`, { headers: { Accept: 'application/json' } });
        const json = await res.json();
        if (json && !json.erro) {
          const logradouro = document.getElementById('logradouro');
          const bairro = document.getElementById('bairro');
          const cidade = document.getElementById('cidade');
          const uf = document.getElementById('uf');
          if (logradouro && !String(logradouro.value || '').trim()) logradouro.value = json.logradouro || '';
          if (bairro && !String(bairro.value || '').trim()) bairro.value = json.bairro || '';
          if (cidade && !String(cidade.value || '').trim()) cidade.value = json.localidade || '';
          if (uf && !String(uf.value || '').trim()) uf.value = json.uf || '';
          buildEndereco();
          return;
        }
        cepInput.setCustomValidity('CEP não encontrado');
        cepInput.reportValidity();
      } catch (e) {
        cepInput.setCustomValidity('Não foi possível buscar o CEP');
        cepInput.reportValidity();
      }
    });

    ['logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf'].forEach((id) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('input', buildEndereco);
      el.addEventListener('blur', buildEndereco);
    });
  }

  const aaCep = document.getElementById('aaCep');
  if (aaCep) {
    const sync = () => {
      const before = aaCep.value;
      const after = formatCep(before);
      if (after !== before) aaCep.value = after;
    };
    aaCep.addEventListener('input', sync);
    aaCep.addEventListener('blur', sync);
  }

  const areaDataEl = document.getElementById('areaAtuacaoData');
  if (areaDataEl) {
    const ufSel = document.getElementById('aaUf');
    const cidadeSel = document.getElementById('aaCidade');
    const cidadeList = document.getElementById('aaCidadeList');
    const cepInput = document.getElementById('aaCep');
    const cepList = document.getElementById('aaCepList');
    if (ufSel && cidadeSel) {
      let data = {};
      try {
        data = JSON.parse(areaDataEl.textContent || '{}') || {};
      } catch (e) {
        data = {};
      }
      const cidadesPorUf = data.cidadesPorUf || {};
      const cepsPorUfCidade = data.cepsPorUfCidade || {};
      const prefixesPorUfCidade = data.prefixesPorUfCidade || {};
      const ibgeCache = {};
      const cidadeValue = () => String(cidadeSel.value || '').trim();
      let allCitiesForUf = [];
      const setCidadeOptions = (items) => {
        if (cidadeSel instanceof HTMLSelectElement) {
          cidadeSel.innerHTML = '';
          const first = document.createElement('option');
          first.value = '';
          first.textContent = 'Selecione...';
          cidadeSel.appendChild(first);
          if (items.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Nenhuma cidade encontrada';
            cidadeSel.appendChild(opt);
            return;
          }
          items.forEach((c) => {
            const opt = document.createElement('option');
            opt.value = String(c || '');
            opt.textContent = String(c || '');
            cidadeSel.appendChild(opt);
          });
          return;
        }
        if (cidadeList instanceof HTMLDataListElement) {
          cidadeList.innerHTML = '';
          items.forEach((c) => {
            const opt = document.createElement('option');
            opt.value = String(c || '');
            cidadeList.appendChild(opt);
          });
        }
      };
      const updateCidadeList = (query) => {
        if (!(cidadeList instanceof HTMLDataListElement)) return;
        const q = String(query || '').trim().toLowerCase();
        if (q.length < 2) {
          setCidadeOptions(allCitiesForUf.slice(0, 80));
          return;
        }
        const hits = allCitiesForUf
          .filter((c) => String(c || '').toLowerCase().includes(q))
          .slice(0, 120);
        setCidadeOptions(hits);
      };
      const loadIbge = async (uf) => {
        const key = String(uf || '').trim().toUpperCase();
        if (!key) return [];
        if (Array.isArray(ibgeCache[key])) return ibgeCache[key];
        try {
          const res = await fetch(`https://servicodados.ibge.gov.br/api/v1/localidades/estados/${key}/municipios?orderBy=nome`, {
            headers: { Accept: 'application/json' },
          });
          const json = await res.json();
          const items = Array.isArray(json) ? json.map((m) => String(m && m.nome ? m.nome : '').trim()).filter(Boolean) : [];
          ibgeCache[key] = items;
          return items;
        } catch (err) {
          ibgeCache[key] = [];
          return [];
        }
      };

      const render = async () => {
        const uf = String(ufSel.value || '').trim().toUpperCase();
        const fromDb = Array.isArray(cidadesPorUf[uf]) ? cidadesPorUf[uf] : [];
        let ibgeItems = [];
        if (uf) {
          ibgeItems = await loadIbge(uf);
        }
        const merged = [...fromDb, ...ibgeItems].map((c) => String(c || '').trim()).filter(Boolean);
        const items = Array.from(new Set(merged));
        if (uf && items.length > 0) {
          cidadesPorUf[uf] = items;
        }
        allCitiesForUf = items;
        if (cidadeSel instanceof HTMLSelectElement) {
          setCidadeOptions(items);
        } else {
          updateCidadeList(cidadeValue());
        }
      };
      const renderCeps = () => {
        if (!cepList || !cepInput) return;
        const uf = String(ufSel.value || '').trim().toUpperCase();
        const cityKey = cidadeValue().toLowerCase();
        cepList.innerHTML = '';
        const byCity = cepsPorUfCidade[uf] || {};
        const items = Array.isArray(byCity[cityKey]) ? byCity[cityKey] : [];
        const byCityPrefix = prefixesPorUfCidade[uf] || {};
        const prefixes = Array.isArray(byCityPrefix[cityKey]) ? byCityPrefix[cityKey] : [];
        items.forEach((d) => {
          const digits = digitsOnly(d);
          if (digits.length !== 8) return;
          const opt = document.createElement('option');
          opt.value = `${digits.slice(0, 5)}-${digits.slice(5)}`;
          cepList.appendChild(opt);
        });
        prefixes.forEach((p) => {
          const d = digitsOnly(p);
          if (d.length !== 5) return;
          const opt = document.createElement('option');
          opt.value = d;
          cepList.appendChild(opt);
        });
        if (items.length === 1 && digitsOnly(cepInput.value).length === 0) {
          const digits = digitsOnly(items[0]);
          if (digits.length === 8) cepInput.value = `${digits.slice(0, 5)}-${digits.slice(5)}`;
        }
      };

      const renderCepsAsync = async () => {
        if (!cepList || !cepInput) return;
        const uf = String(ufSel.value || '').trim().toUpperCase();
        const cidade = cidadeValue();
        const cityKey = cidade.toLowerCase();
        const byCity = cepsPorUfCidade[uf] || {};
        const items = Array.isArray(byCity[cityKey]) ? byCity[cityKey] : [];
        renderCeps();
        if (items.length > 0) return;
      };
      ufSel.addEventListener('change', async () => {
        if (cidadeSel instanceof HTMLSelectElement) {
          cidadeSel.innerHTML = '<option value="">Carregando...</option>';
        } else if (cidadeList instanceof HTMLDataListElement) {
          cidadeList.innerHTML = '';
        }
        cidadeSel.value = '';
        if (cepInput) cepInput.value = '';
        if (cepList) cepList.innerHTML = '';
        await render();
        renderCepsAsync();
      });
      cidadeSel.addEventListener('change', () => {
        renderCepsAsync();
        updateCidadeList(cidadeValue());
      });
      cidadeSel.addEventListener('input', () => {
        renderCepsAsync();
        updateCidadeList(cidadeValue());
      });
      render().then(renderCepsAsync);
    }
  }

  const osDataEl = document.getElementById('osFormData');
  const osData = osDataEl ? JSON.parse(osDataEl.textContent || '{}') : {};

  const parseBr = (value) => {
    if (value === null || value === undefined) return 0;
    const s = String(value).trim();
    if (s === '') return 0;
    const cleaned = s.replace(/\./g, '').replace(/\s+/g, '').replace(',', '.');
    const n = Number.parseFloat(cleaned);
    return Number.isFinite(n) ? n : 0;
  };

  const formatBr = (n) => {
    const v = Number.isFinite(n) ? n : 0;
    return v.toFixed(2).replace('.', ',');
  };

  const osStatus = document.getElementById('osStatus');
  const osValor = document.getElementById('osValor');
  if (osStatus && osValor) {
    const sync = () => {
      const disabled = osStatus.value === 'aguardando_visita';
      osValor.disabled = disabled;
      if (disabled) osValor.value = '0,00';
    };
    osStatus.addEventListener('change', sync);
    sync();
  }

  const servTipoCobranca = document.getElementById('servTipoCobranca');
  const servPrecificacaoFields = document.getElementById('servPrecificacaoFields');
  const servCusto = document.getElementById('servCusto');
  const servMargem = document.getElementById('servMargem');
  const servPreco = document.getElementById('servPreco');
  if (servTipoCobranca && servPrecificacaoFields && servCusto && servMargem && servPreco) {
    const calc = () => {
      const custo = parseBr(servCusto.value);
      const margem = parseBr(servMargem.value);
      const preco = custo * (1 + margem / 100);
      servPreco.value = formatBr(preco);
    };
    const sync = () => {
      const on = String(servTipoCobranca.value || '').trim() !== '';
      servPrecificacaoFields.classList.toggle('d-none', !on);
      if (on) calc();
    };
    servTipoCobranca.addEventListener('change', sync);
    servCusto.addEventListener('input', calc);
    servMargem.addEventListener('input', calc);
    servCusto.addEventListener('blur', () => {
      servCusto.value = formatBr(parseBr(servCusto.value));
      calc();
    });
    servMargem.addEventListener('blur', () => {
      servMargem.value = formatBr(parseBr(servMargem.value));
      calc();
    });
    sync();
  }

  const servDuracaoWrap = document.getElementById('servDuracaoWrap');
  const servDuracao = document.getElementById('servDuracao');
  if (servTipoCobranca && servDuracaoWrap && servDuracao) {
    const sync = () => {
      const tipo = String(servTipoCobranca.value || '').trim();
      const show = tipo === 'diaria';
      servDuracaoWrap.classList.toggle('d-none', !show);
      servDuracao.disabled = !show;
      if (!show) servDuracao.value = '';
    };
    servTipoCobranca.addEventListener('change', sync);
    sync();
  }

  const colabCategoria = document.getElementById('colabCategoria');
  const colabServicoPicker = document.getElementById('colabServicoPicker');
  const colabServicosBox = document.getElementById('colabServicosBox');
  if (colabServicoPicker && colabServicosBox) {
    const selectedIds = new Set(
      Array.from(colabServicosBox.querySelectorAll('input[name="servico_ids[]"]')).map((i) => String(i.value || '').trim()).filter(Boolean)
    );

    const catsSelected = () => (colabCategoria ? Array.from(colabCategoria.selectedOptions).map((o) => String(o.value || '').trim()).filter(Boolean) : []);

    const filterPicker = () => {
      if (!colabServicoPicker) return;
      const cats = catsSelected();
      Array.from(colabServicoPicker.options).forEach((opt) => {
        if (!opt.value) {
          opt.hidden = false;
          return;
        }
        const optCat = String(opt.dataset.cat || '').trim();
        const match = cats.length > 0 ? cats.includes(optCat) : true;
        opt.hidden = !match;
      });
    };

    const addServico = (sid, label) => {
      const id = String(sid || '').trim();
      if (!id || selectedIds.has(id)) return;
      selectedIds.add(id);
      const wrap = document.createElement('div');
      wrap.className = 'col-12 col-md-6 col-lg-4 col-xl-3';
      wrap.dataset.servicoId = id;
      const inputId = `colabServ${id}`;
      wrap.innerHTML = `<div class="form-check"><input class="form-check-input" type="checkbox" name="servico_ids[]" value="${id}" id="${inputId}" checked><label class="form-check-label" for="${inputId}"></label></div>`;
      const lab = wrap.querySelector('label');
      if (lab) lab.textContent = label;
      colabServicosBox.appendChild(wrap);
    };

    colabServicoPicker.addEventListener('change', () => {
      const opt = colabServicoPicker.selectedOptions && colabServicoPicker.selectedOptions[0] ? colabServicoPicker.selectedOptions[0] : null;
      const sid = opt ? String(opt.value || '').trim() : '';
      if (!sid) return;
      addServico(sid, opt ? String(opt.textContent || '') : sid);
      colabServicoPicker.value = '';
    });

    colabServicosBox.addEventListener('change', (e) => {
      const t = e.target;
      if (!(t instanceof HTMLInputElement)) return;
      if (t.name !== 'servico_ids[]') return;
      if (!t.checked) {
        const id = String(t.value || '').trim();
        selectedIds.delete(id);
        const item = t.closest('[data-servico-id]');
        if (item) item.remove();
      }
    });

    if (colabCategoria) {
      colabCategoria.addEventListener('change', filterPicker);
    }
    filterPicker();
  }

  const servicosBody = document.getElementById('osServicosBody');
  const tplServico = document.getElementById('tplOsServicoRow');
  const addServicoBtn = document.getElementById('osAddServico');
  const colabsPorServico = osData.colabsPorServico || {};

  const applyColabFilter = (row) => {
    const servSel = row.querySelector('.os-servico-select');
    const colabSel = row.querySelector('.os-colab-select');
    if (!servSel || !colabSel) return;
    const sid = String(servSel.value || '');
    const allowed = Array.isArray(colabsPorServico[sid]) ? colabsPorServico[sid].map(String) : [];
    const limit = allowed.length > 0;
    Array.from(colabSel.options).forEach((opt) => {
      if (!opt.value) {
        opt.hidden = false;
        return;
      }
      opt.hidden = limit ? !allowed.includes(String(opt.value)) : false;
    });
    if (limit && colabSel.value && Array.from(colabSel.options).some((o) => o.value === colabSel.value && o.hidden)) {
      colabSel.value = '';
    }
  };

  if (servicosBody && tplServico && addServicoBtn) {
    const refreshAll = () => {
      Array.from(servicosBody.querySelectorAll('.os-servico-row')).forEach((row) => applyColabFilter(row));
    };

    servicosBody.addEventListener('change', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (target.classList.contains('os-servico-select')) {
        const row = target.closest('.os-servico-row');
        if (row) applyColabFilter(row);
      }
    });

    servicosBody.addEventListener('click', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (!target.classList.contains('os-remove-servico')) return;
      const rows = Array.from(servicosBody.querySelectorAll('.os-servico-row'));
      const row = target.closest('.os-servico-row');
      if (!row) return;
      if (rows.length <= 1) {
        const servSel = row.querySelector('.os-servico-select');
        const colabSel = row.querySelector('.os-colab-select');
        if (servSel) servSel.value = '';
        if (colabSel) colabSel.value = '';
        applyColabFilter(row);
        return;
      }
      row.remove();
    });

    addServicoBtn.addEventListener('click', () => {
      const frag = tplServico.content.cloneNode(true);
      const row = frag.querySelector('.os-servico-row');
      servicosBody.appendChild(frag);
      if (row) applyColabFilter(row);
    });

    refreshAll();
  }

  const materiaisBody = document.getElementById('osMateriaisBody');
  const tplMaterial = document.getElementById('tplOsMaterialRow');
  const addMaterialBtn = document.getElementById('osAddMaterial');
  const totalCustoEl = document.getElementById('osTotalCusto');
  const totalVendaEl = document.getElementById('osTotalVenda');
  const materiaisMap = osData.materiais || {};

  const syncMaterialRow = (row, fromChange) => {
    const sel = row.querySelector('.os-material-select');
    const qtd = row.querySelector('.os-material-qtd');
    const un = row.querySelector('.os-material-un');
    const custo = row.querySelector('.os-material-custo');
    const venda = row.querySelector('.os-material-venda');
    if (!sel || !un || !qtd || !custo || !venda) return;
    const mid = String(sel.value || '');
    const ref = materiaisMap[mid];
    if (ref) {
      un.value = ref.unidade_medida || 'un';
      const custoVal = String(custo.value || '').trim();
      const vendaVal = String(venda.value || '').trim();
      if (fromChange || custoVal === '' || parseBr(custoVal) === 0) custo.value = formatBr(Number(ref.valor_custo || 0));
      if (fromChange || vendaVal === '' || parseBr(vendaVal) === 0) venda.value = formatBr(Number(ref.valor_venda || 0));
    }
    const qtVal = String(qtd.value || '').trim();
    if (qtVal === '') qtd.value = '1,000';
  };

  const calcTotals = () => {
    if (!materiaisBody || !totalCustoEl || !totalVendaEl) return;
    let tc = 0;
    let tv = 0;
    Array.from(materiaisBody.querySelectorAll('.os-material-row')).forEach((row) => {
      const qtd = row.querySelector('.os-material-qtd');
      const custo = row.querySelector('.os-material-custo');
      const venda = row.querySelector('.os-material-venda');
      if (!qtd || !custo || !venda) return;
      const q = Math.max(0, parseBr(qtd.value));
      tc += q * parseBr(custo.value);
      tv += q * parseBr(venda.value);
    });
    totalCustoEl.textContent = formatBr(tc);
    totalVendaEl.textContent = formatBr(tv);
  };

  if (materiaisBody && tplMaterial && addMaterialBtn) {
    materiaisBody.addEventListener('change', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (target.classList.contains('os-material-select')) {
        const row = target.closest('.os-material-row');
        if (row) syncMaterialRow(row, true);
        calcTotals();
      }
    });
    materiaisBody.addEventListener('input', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (target.classList.contains('os-material-qtd') || target.classList.contains('os-material-custo') || target.classList.contains('os-material-venda')) {
        calcTotals();
      }
    });
    materiaisBody.addEventListener('click', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (!target.classList.contains('os-remove-material')) return;
      const rows = Array.from(materiaisBody.querySelectorAll('.os-material-row'));
      const row = target.closest('.os-material-row');
      if (!row) return;
      if (rows.length <= 1) {
        const sel = row.querySelector('.os-material-select');
        const qtd = row.querySelector('.os-material-qtd');
        const un = row.querySelector('.os-material-un');
        const custo = row.querySelector('.os-material-custo');
        const venda = row.querySelector('.os-material-venda');
        if (sel) sel.value = '';
        if (qtd) qtd.value = '1,000';
        if (un) un.value = 'un';
        if (custo) custo.value = '0,00';
        if (venda) venda.value = '0,00';
        calcTotals();
        return;
      }
      row.remove();
      calcTotals();
    });
    addMaterialBtn.addEventListener('click', () => {
      const frag = tplMaterial.content.cloneNode(true);
      const row = frag.querySelector('.os-material-row');
      materiaisBody.appendChild(frag);
      if (row) syncMaterialRow(row, false);
      calcTotals();
    });
    Array.from(materiaisBody.querySelectorAll('.os-material-row')).forEach((row) => syncMaterialRow(row, false));
    calcTotals();
  }

  const agNovoClienteToggle = document.getElementById('agNovoClienteToggle');
  const agNovoClienteFields = document.getElementById('agNovoClienteFields');
  const agClienteSelect = document.getElementById('agClienteSelect');
  if (agNovoClienteToggle && agNovoClienteFields && agClienteSelect) {
    const nomeInput = agNovoClienteFields.querySelector('input[name="novo_cliente_nome"]');
    const syncNovoCliente = () => {
      const on = agNovoClienteToggle.checked;
      agNovoClienteFields.classList.toggle('d-none', !on);
      agClienteSelect.disabled = on;
      agClienteSelect.required = !on;
      if (nomeInput) nomeInput.required = on;
      if (on) agClienteSelect.value = '';
    };
    agNovoClienteToggle.addEventListener('change', syncNovoCliente);
    syncNovoCliente();
  }

  const agMateriaisBody = document.getElementById('agMateriaisBody');
  const agTplMaterial = document.getElementById('tplAgMaterialRow');
  const agAddMaterial = document.getElementById('agAddMaterial');
  if (agMateriaisBody && agTplMaterial && agAddMaterial) {
    const syncAgMaterialRow = (row, fromChange) => {
      const sel = row.querySelector('.ag-material-select');
      const qtd = row.querySelector('.ag-material-qtd');
      const un = row.querySelector('.ag-material-un');
      if (!(sel instanceof HTMLSelectElement)) return;
      if (!(qtd instanceof HTMLInputElement)) return;
      if (!(un instanceof HTMLInputElement)) return;
      const opt = sel.selectedOptions && sel.selectedOptions[0] ? sel.selectedOptions[0] : null;
      const unit = opt ? String(opt.dataset.un || '').trim() : '';
      if (unit !== '') {
        un.value = unit;
      } else if (fromChange) {
        un.value = 'un';
      }
      if (String(qtd.value || '').trim() === '') {
        qtd.value = '1,000';
      }
    };

    agMateriaisBody.addEventListener('click', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (!target.classList.contains('ag-remove-material')) return;
      const rows = Array.from(agMateriaisBody.querySelectorAll('.ag-material-row'));
      const row = target.closest('.ag-material-row');
      if (!row) return;
      if (rows.length <= 1) {
        const sel = row.querySelector('select[name="ag_material_id[]"]');
        const qtd = row.querySelector('input[name="ag_material_qtd[]"]');
        const un = row.querySelector('input[name="ag_material_un[]"]');
        const col = row.querySelector('select[name="ag_material_colaborador_id[]"]');
        const t = row.querySelector('input[name="ag_material_tempo_min[]"]');
        if (sel instanceof HTMLSelectElement) sel.value = '';
        if (qtd instanceof HTMLInputElement) qtd.value = '1,000';
        if (un instanceof HTMLInputElement) un.value = 'un';
        if (col instanceof HTMLSelectElement) col.value = '';
        if (t instanceof HTMLInputElement) t.value = '';
        return;
      }
      row.remove();
    });
    agMateriaisBody.addEventListener('change', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (!target.classList.contains('ag-material-select')) return;
      const row = target.closest('.ag-material-row');
      if (!row) return;
      syncAgMaterialRow(row, true);
    });
    agAddMaterial.addEventListener('click', () => {
      const frag = agTplMaterial.content.cloneNode(true);
      agMateriaisBody.appendChild(frag);
      const rows = agMateriaisBody.querySelectorAll('.ag-material-row');
      const row = rows.length > 0 ? rows[rows.length - 1] : null;
      if (row) syncAgMaterialRow(row, false);
    });
    Array.from(agMateriaisBody.querySelectorAll('.ag-material-row')).forEach((row) => syncAgMaterialRow(row, false));
  }

  const colabFotoInput = document.getElementById('colabFotoInput');
  const colabFotoPreview = document.getElementById('colabFotoPreview');
  const colabCaptureBtn = document.getElementById('colabCaptureBtn');
  const colabCaptureModalEl = document.getElementById('colabCaptureModal');
  const colabCaptureVideo = document.getElementById('colabCaptureVideo');
  const colabCaptureCanvas = document.getElementById('colabCaptureCanvas');
  const colabCaptureTake = document.getElementById('colabCaptureTake');
  if (colabFotoInput && colabFotoPreview) {
    let previewUrl = null;
    const setPreview = (file) => {
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
      }
      if (!file) {
        colabFotoPreview.style.display = 'none';
        colabFotoPreview.removeAttribute('src');
        return;
      }
      previewUrl = URL.createObjectURL(file);
      colabFotoPreview.src = previewUrl;
      colabFotoPreview.style.display = 'block';
    };
    colabFotoInput.addEventListener('change', () => {
      const file = colabFotoInput.files && colabFotoInput.files[0] ? colabFotoInput.files[0] : null;
      setPreview(file);
    });

    if (colabCaptureBtn && colabCaptureModalEl && colabCaptureVideo && colabCaptureCanvas && colabCaptureTake && window.bootstrap) {
      const modal = new window.bootstrap.Modal(colabCaptureModalEl);
      let stream = null;
      const stop = () => {
        if (stream) {
          stream.getTracks().forEach((t) => t.stop());
          stream = null;
        }
        colabCaptureVideo.srcObject = null;
      };
      colabCaptureModalEl.addEventListener('hidden.bs.modal', stop);
      colabCaptureModalEl.addEventListener('shown.bs.modal', async () => {
        stop();
        try {
          stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
          colabCaptureVideo.srcObject = stream;
          await colabCaptureVideo.play();
        } catch (e) {
          stop();
          modal.hide();
          window.alert('Não foi possível acessar a câmera.');
        }
      });
      colabCaptureBtn.addEventListener('click', () => modal.show());
      colabCaptureTake.addEventListener('click', () => {
        const w = colabCaptureVideo.videoWidth || 0;
        const h = colabCaptureVideo.videoHeight || 0;
        if (!w || !h) return;
        colabCaptureCanvas.width = w;
        colabCaptureCanvas.height = h;
        const ctx = colabCaptureCanvas.getContext('2d');
        if (!ctx) return;
        ctx.drawImage(colabCaptureVideo, 0, 0, w, h);
        colabCaptureCanvas.toBlob((blob) => {
          if (!blob) return;
          const file = new File([blob], `colaborador-${Date.now()}.jpg`, { type: 'image/jpeg' });
          const dt = new DataTransfer();
          dt.items.add(file);
          colabFotoInput.files = dt.files;
          setPreview(file);
          modal.hide();
        }, 'image/jpeg', 0.9);
      });
    }
  }

  const colabSignupNome = document.getElementById('colabSignupNome');
  const colabSignupTelefone = document.getElementById('colabSignupTelefone');
  const colabSignupEmail = document.getElementById('colabSignupEmail');
  const colabSignupPhoneHint = document.getElementById('colabSignupPhoneHint');
  const colabSignupEmailHint = document.getElementById('colabSignupEmailHint');

  const normalizeSpaces = (value) => String(value || '').replace(/\s+/g, ' ').trim();
  const titleCasePt = (value) => {
    const s = normalizeSpaces(value);
    if (!s) return '';
    const lowerWords = new Set(['da', 'de', 'do', 'das', 'dos', 'e']);
    const parts = s.split(' ').filter(Boolean);
    return parts
      .map((w, idx) => {
        const wl = w.toLowerCase();
        if (idx > 0 && lowerWords.has(wl)) return wl;
        return wl.charAt(0).toUpperCase() + wl.slice(1);
      })
      .join(' ');
  };

  const digitsOnly2 = (value) => String(value || '').replace(/\D+/g, '');
  const formatPhoneBr = (value) => {
    const d = digitsOnly2(value);
    if (d.length < 10) return d;
    const dd = d.slice(0, 2);
    if (d.length === 10) return `(${dd}) ${d.slice(2, 6)}-${d.slice(6, 10)}`;
    if (d.length >= 11) return `(${dd}) ${d.slice(2, 7)}-${d.slice(7, 11)}`;
    return d;
  };

  const setHintWithAction = (el, text, actionLabel, action) => {
    if (!el) return;
    el.innerHTML = '';
    const span = document.createElement('span');
    span.textContent = text;
    el.appendChild(span);
    if (actionLabel) {
      el.appendChild(document.createTextNode(' '));
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-link p-0 align-baseline';
      btn.textContent = actionLabel;
      btn.addEventListener('click', action);
      el.appendChild(btn);
    }
  };

  if (colabSignupNome) {
    colabSignupNome.addEventListener('blur', () => {
      const next = titleCasePt(colabSignupNome.value);
      if (next && next !== colabSignupNome.value) colabSignupNome.value = next;
    });
  }

  if (colabSignupTelefone) {
    colabSignupTelefone.addEventListener('blur', () => {
      const next = formatPhoneBr(colabSignupTelefone.value);
      if (next && next !== colabSignupTelefone.value) colabSignupTelefone.value = next;
      const d = digitsOnly2(colabSignupTelefone.value);
      if (colabSignupPhoneHint && d.length >= 10) {
        setHintWithAction(colabSignupPhoneHint, `Número detectado: ${d}`, '', () => {});
      }
    });
  }

  if (colabSignupEmail) {
    const suggestEmail = () => {
      const raw = normalizeSpaces(colabSignupEmail.value).replace(/\s+/g, '');
      if (raw !== colabSignupEmail.value) colabSignupEmail.value = raw;
      const v = String(raw || '').toLowerCase();
      if (!v || !v.includes('@')) return;
      const parts = v.split('@');
      if (parts.length !== 2) return;
      const user = parts[0];
      const domain = parts[1];
      if (!user || !domain) return;

      const fixes = {
        'gmail.con': 'gmail.com',
        'gamil.com': 'gmail.com',
        'hotmial.com': 'hotmail.com',
        'outllok.com': 'outlook.com',
        'outlook.con': 'outlook.com',
        'yahoo.con': 'yahoo.com',
      };

      let suggestedDomain = fixes[domain] || domain;
      if (suggestedDomain === 'gmail' || suggestedDomain === 'hotmail' || suggestedDomain === 'outlook' || suggestedDomain === 'yahoo') {
        suggestedDomain = `${suggestedDomain}.com`;
      }

      const suggestion = `${user}@${suggestedDomain}`;
      if (suggestion !== v && colabSignupEmailHint) {
        setHintWithAction(colabSignupEmailHint, `Sugestão: ${suggestion}`, 'usar', () => {
          colabSignupEmail.value = suggestion;
          setHintWithAction(colabSignupEmailHint, 'Esse email será seu login.', '', () => {});
          colabSignupEmail.focus();
        });
      }
    };
    colabSignupEmail.addEventListener('blur', suggestEmail);
  }
})();
