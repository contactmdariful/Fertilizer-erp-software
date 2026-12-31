// Pickers and the one reusable form popup.
import { useEffect, useRef, useState } from 'react';
import { Image, Pressable, View } from 'react-native';
import { get, post } from './api';
import { pickImage, upload } from './device';
import { date, latin, money, today } from './lib';
import { can, openForm, set, useStore } from './store';
import { C } from './theme';
import { Badge, Button, Icon, Input, Sheet, T, Toggle } from './ui';

const Box = ({ label, text, placeholder, onPress, icon = 'chevron-down' }) => (
  <View>
    {label ? <T size={13} weight="600" color={C.muted2} style={{ marginBottom: 3 }}>{label}</T> : null}
    <Pressable accessibilityRole="button" accessibilityLabel={label || placeholder} onPress={onPress} style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderWidth: 1.3, borderColor: C.border, borderRadius: 10, paddingHorizontal: 11, minHeight: 46, gap: 6 }}>
      <T weight="500" size={16} color={text ? C.ink : '#8A97AD'} style={{ flex: 1 }}>{text || placeholder || 'বেছে নিন'}</T>
      <Icon name={icon} color={C.muted} />
    </Pressable>
  </View>
);

const Option = ({ selected, label, sub, onPress, check }) => (
  <Pressable onPress={onPress} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: selected ? C.tealSoft : '#fff', borderRadius: 11, padding: 12, borderWidth: 1, borderColor: selected ? C.teal : C.line2 }}>
    <View style={{ flex: 1 }}>
      <T weight="600">{label}</T>
      {sub ? <T size={12.5} color={C.muted}>{sub}</T> : null}
    </View>
    <Icon name={check ? (selected ? 'checkbox-marked' : 'checkbox-blank-outline') : selected ? 'radiobox-marked' : 'radiobox-blank'} color={selected ? C.teal : C.muted} />
  </Pressable>
);

export function Select({ label, value, options, onChange, placeholder }) {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const current = options.find((o) => o.value === value);
  const shown = options.filter((o) => o.label.toLowerCase().includes(q.trim().toLowerCase()));
  return (
    <>
      <Box label={label} text={current?.label} placeholder={placeholder} onPress={() => { setQ(''); setOpen(true); }} />
      {open ? (
        <Sheet title={label || 'বেছে নিন'} onClose={() => setOpen(false)}>
          {options.length > 8 ? <Input placeholder="খুঁজুন" value={q} onChangeText={setQ} /> : null}
          {shown.map((o) => (
            <Option key={String(o.value)} label={o.label} sub={o.sub} selected={o.value === value} onPress={() => { onChange(o.value); setOpen(false); }} />
          ))}
          {!shown.length ? <T color={C.muted}>কিছু পাওয়া যায়নি</T> : null}
        </Sheet>
      ) : null}
    </>
  );
}

const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
const iso = (y, m, d) => new Date(Date.UTC(y, m, d)).toISOString().slice(0, 10);

export function DateField({ label, value, onChange, max, placeholder, clearable }) {
  const [open, setOpen] = useState(false);
  const [view, setView] = useState([2026, 0]);
  const [y, m] = view;
  const move = (by) => {
    const d = new Date(Date.UTC(y, m + by, 1));
    setView([d.getUTCFullYear(), d.getUTCMonth()]);
  };
  const start = new Date(Date.UTC(y, m, 1)).getUTCDay();
  const days = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
  const cells = [...Array(start).fill(0), ...Array.from({ length: days }, (_, i) => i + 1)];
  while (cells.length % 7) cells.push(0);
  return (
    <>
      <Box label={label} text={value ? date(value) : ''} placeholder={placeholder || 'তারিখ'} icon="calendar-month-outline" onPress={() => { const base = value || today(); setView([Number(base.slice(0, 4)), Number(base.slice(5, 7)) - 1]); setOpen(true); }} />
      {open ? (
        <Sheet title={label || 'তারিখ বাছুন'} onClose={() => setOpen(false)} footer={
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button style={{ flex: 1 }} kind="soft" title="আজ" onPress={() => { onChange(today()); setOpen(false); }} />
            {clearable ? <Button style={{ flex: 1 }} kind="plain" title="মুছে দিন" onPress={() => { onChange(''); setOpen(false); }} /> : null}
          </View>
        }>
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
            <Button small kind="plain" title="‹ আগের" onPress={() => move(-1)} />
            <T weight="700">{MONTHS[m]} {y}</T>
            <Button small kind="plain" title="পরের ›" onPress={() => move(1)} />
          </View>
          <View style={{ flexDirection: 'row' }}>
            {['রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহ', 'শুক্র', 'শনি'].map((d) => <T key={d} size={12} color={C.muted} style={{ flex: 1, textAlign: 'center' }}>{d}</T>)}
          </View>
          {Array.from({ length: cells.length / 7 }, (_, w) => (
            <View key={w} style={{ flexDirection: 'row' }}>
              {cells.slice(w * 7, w * 7 + 7).map((d, i) => {
                const day = d ? iso(y, m, d) : '';
                const off = !d || (max && day > max);
                return (
                  <Pressable key={i} disabled={off} onPress={() => { onChange(day); setOpen(false); }} style={{ flex: 1, alignItems: 'center', justifyContent: 'center', height: 42, borderRadius: 10, backgroundColor: day && day === value ? C.teal : 'transparent' }}>
                    <T weight="500" color={day && day === value ? '#fff' : off ? '#B6C0D2' : C.ink}>{d || ''}</T>
                  </Pressable>
                );
              })}
            </View>
          ))}
        </Sheet>
      ) : null}
    </>
  );
}

export function PhotoField({ label, value, onChange }) {
  const choose = async (camera) => {
    const asset = await pickImage(camera);
    if (asset) onChange({ uri: asset.uri, file: upload(asset) });
  };
  return (
    <View style={{ gap: 6 }}>
      <T size={13} weight="600" color={C.muted2}>{label}</T>
      {value ? <Image source={{ uri: value.uri }} style={{ height: 140, borderRadius: 10 }} resizeMode="cover" /> : null}
      <View style={{ flexDirection: 'row', gap: 8 }}>
        <Button style={{ flex: 1 }} small kind="plain" icon="camera-outline" title="ছবি তুলুন" onPress={() => choose(true)} />
        <Button style={{ flex: 1 }} small kind="plain" icon="image-outline" title="গ্যালারি" onPress={() => choose(false)} />
        {value ? <Button small kind="danger" title="বাদ" onPress={() => onChange(null)} /> : null}
      </View>
    </View>
  );
}

const resolve = (value, model) => (typeof value === 'function' ? value(model) : value);

export function Field({ field: f, model, update }) {
  const value = model[f.key];
  const label = resolve(f.label, model) + (f.required ? ' *' : '');
  const hint = resolve(f.hint, model);
  let input;
  if (f.type === 'select') input = <Select label={label} value={value} options={resolve(f.options, model)} onChange={(v) => update(f.key, v)} />;
  else if (f.type === 'date') input = <DateField label={label} value={value} max={f.max} clearable={!f.required} onChange={(v) => update(f.key, v)} />;
  else if (f.type === 'checkbox') input = <Toggle label={label} value={value} onChange={(v) => update(f.key, v)} />;
  else if (f.type === 'file') input = <PhotoField label={label} value={value} onChange={(v) => update(f.key, v)} />;
  else if (f.type === 'checks') {
    const chosen = value || [];
    input = (
      <View style={{ gap: 6 }}>
        <T size={13} weight="600" color={C.muted2}>{label}</T>
        {resolve(f.options, model).map((o) => (
          <Option check key={String(o.value)} label={o.label} selected={chosen.includes(o.value)} onPress={() => update(f.key, chosen.includes(o.value) ? chosen.filter((x) => x !== o.value) : [...chosen, o.value])} />
        ))}
      </View>
    );
  } else {
    input = (
      <View style={{ gap: 6 }}>
        <Input
          label={label}
          value={value}
          onChangeText={(v) => update(f.key, ['money', 'number', 'tel'].includes(f.type) ? latin(v) : v)}
          keyboardType={f.type === 'money' ? 'decimal-pad' : f.type === 'number' ? (f.signed ? 'numbers-and-punctuation' : 'decimal-pad') : f.type === 'tel' ? 'phone-pad' : f.type === 'email' ? 'email-address' : 'default'}
          autoCapitalize={f.type === 'email' || f.type === 'password' ? 'none' : undefined}
          secureTextEntry={f.type === 'password'}
          multiline={f.type === 'textarea'}
        />
        {f.suggest ? (
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
            {f.suggest.map((x) => <Button key={x} small kind={value === x ? 'soft' : 'plain'} title={x} onPress={() => update(f.key, x)} />)}
          </View>
        ) : null}
      </View>
    );
  }
  return (
    <View>
      {input}
      {hint ? <T size={12} color={C.muted}>{hint}</T> : null}
    </View>
  );
}

function FormSheet({ dialog }) {
  const [model, setModel] = useState(dialog.model);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const update = (key, value) => { setModel((m) => ({ ...m, [key]: value })); setError(''); };
  const fields = dialog.fields.filter((f) => !f.show || f.show(model));
  const close = (result) => {
    set({ dialog: null });
    dialog.resolve(result);
  };
  async function submit() {
    const missing = fields.find((f) => f.required && (model[f.key] === undefined || model[f.key] === null || String(model[f.key]).trim() === ''));
    if (missing) return setError(`${resolve(missing.label, model)} দিন`);
    setBusy(true);
    try {
      const result = await dialog.submit(model);
      close(result ?? true);
    } catch (e) {
      setError(e.message);
      setBusy(false);
      if (!e.handled) console.warn(e);
    }
  }
  return (
    <Sheet
      title={dialog.title}
      onClose={() => close(false)}
      footer={
        <>
          {error ? <T color={C.red} weight="600">{error}</T> : null}
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button style={{ flex: 1 }} kind="plain" title="থাক" onPress={() => close(false)} />
            <Button style={{ flex: 2 }} kind={dialog.danger ? 'danger' : 'primary'} title={dialog.ok} busy={busy} onPress={submit} />
          </View>
        </>
      }
    >
      {dialog.note ? <T color={C.muted}>{dialog.note}</T> : null}
      {fields.map((f) => <Field key={f.key} field={f} model={model} update={update} />)}
    </Sheet>
  );
}

export function FormHost() {
  const { dialog } = useStore();
  return dialog ? <FormSheet key={dialog.id} dialog={dialog} /> : null;
}

/** Find a customer or supplier by name or mobile, or add a new one on the spot. */
export function PartyPicker({ type = 'customer', value, onChange, placeholder, label }) {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [found, setFound] = useState(null);
  const ticket = useRef(0);
  useEffect(() => {
    if (!open) return undefined;
    const mine = ++ticket.current;
    const timer = setTimeout(() => {
      get('parties', { type, q, per_page: 20 }).then((r) => mine === ticket.current && setFound(r.data)).catch(() => mine === ticket.current && setFound([]));
    }, 250);
    return () => clearTimeout(timer);
  }, [open, q, type]);

  async function add() {
    const typed = latin(q.trim());
    const mobile = /^0?1\d+$/.test(typed);
    setOpen(false);
    let made;
    await openForm({
      title: type === 'customer' ? 'নতুন কাস্টমার' : 'নতুন সাপ্লায়ার',
      fields: [
        { key: 'name', label: 'নাম', required: true },
        { key: 'mobile', label: 'মোবাইল', type: 'tel' },
        { key: 'address', label: 'ঠিকানা' },
      ],
      model: { name: mobile ? '' : q.trim(), mobile: mobile ? typed : '' },
      submit: async (m) => (made = await post('parties', { ...m, type })),
    });
    if (made?.id) onChange(made);
  }

  if (value) {
    return (
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1.5, borderColor: C.teal, backgroundColor: '#fff', borderRadius: 11, padding: 10 }}>
        <View style={{ flex: 1 }}>
          <T weight="700">{value.name} <T size={13} color={C.muted}>{value.mobile}</T></T>
          {value.balance ? (
            <T size={13} weight="600" color={value.balance > 0 ? C.red : C.green}>
              {value.balance > 0 ? (type === 'customer' ? 'আগের বাকি ' : 'আগের দেনা ') : 'অগ্রিম '}{money(Math.abs(value.balance))}
              {value.credit_limit ? ` · বাকির সীমা ${money(value.credit_limit)}` : ''}
            </T>
          ) : null}
        </View>
        <Button small kind="plain" title="বদলান" onPress={() => onChange(null)} />
      </View>
    );
  }
  return (
    <>
      <Box label={label} placeholder={placeholder || 'নাম বা মোবাইল দিয়ে খুঁজুন'} icon="magnify" onPress={() => { setQ(''); setFound(null); setOpen(true); }} />
      {open ? (
        <Sheet full title={type === 'customer' ? 'কাস্টমার বাছুন' : 'সাপ্লায়ার বাছুন'} onClose={() => setOpen(false)}
          footer={(type === 'customer' ? can('sell') : can('purchase')) ? <Button icon="account-plus-outline" title="নতুন যোগ করুন" onPress={add} /> : null}>
          <Input autoFocus placeholder="নাম বা মোবাইল লিখুন" value={q} onChangeText={setQ} />
          {found === null ? <T color={C.muted}>খোঁজা হচ্ছে…</T> : !found.length ? <T color={C.muted}>পাওয়া যায়নি</T> : found.map((p) => (
            <Pressable key={p.id} onPress={() => { onChange(p); setOpen(false); }} style={{ flexDirection: 'row', backgroundColor: '#fff', borderRadius: 11, padding: 12, borderWidth: 1, borderColor: C.line2, alignItems: 'center', gap: 8 }}>
              <View style={{ flex: 1 }}>
                <T weight="600">{p.name}</T>
                <T size={12.5} color={C.muted}>{p.mobile || p.address || ''}</T>
              </View>
              {p.balance > 0 ? <Badge tone="red" text={`বাকি ${money(p.balance)}`} /> : null}
            </Pressable>
          ))}
        </Sheet>
      ) : null}
    </>
  );
}
