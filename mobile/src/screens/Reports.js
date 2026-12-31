import { useState } from 'react';
import { View } from 'react-native';
import { download, get } from '../api';
import { date, daysAgo, money, monthStart, qty, today } from '../lib';
import { can } from '../store';
import { C } from '../theme';
import { Button, Card, Chip, Empty, Line, Loading, Problem, Screen, Segments, T, useLoad } from '../ui';
import { DateField, PartyPicker, Select } from '../form';

const GROUP_ICON = { 'বিক্রি': 'cart-outline', 'কেনা': 'truck-outline', 'স্টক': 'package-variant-closed', 'লাভ-ক্ষতি': 'trending-up', 'বকেয়া': 'account-clock-outline', 'দেনা': 'truck-alert-outline' };
const PRESETS = { today: ['আজ', () => [today(), today()]], yesterday: ['গতকাল', () => [daysAgo(1), daysAgo(1)]], week: ['7 দিন', () => [daysAgo(6), today()]], month: ['এই মাস', () => [monthStart(), today()]], year: ['এই বছর', () => [`${today().slice(0, 4)}-01-01`, today()]] };

export function Reports({ navigation, route }) {
  const { data, error, reload } = useLoad(() => get('reports', {}, { quiet: true }), []);
  const only = route.params?.group;
  const groups = [...new Set((data || []).map((r) => r.group))].filter((g) => !only || g === only);
  return (
    <Screen title="রিপোর্ট" navigation={navigation} refresh={reload}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : (
        <>
          {groups.map((g) => (
            <Card key={g} style={{ gap: 2 }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 9, marginBottom: 4 }}>
                <Chip icon={GROUP_ICON[g] || 'file-chart-outline'} size={32} />
                <T size={16} weight="700">{g}</T>
              </View>
              {data.filter((r) => r.group === g).map((r) => (
                <Button key={r.key} kind="plain" small title={r.title} icon="chevron-right" style={{ justifyContent: 'space-between', flexDirection: 'row-reverse', minHeight: 42 }} onPress={() => navigation.navigate('Report', { report: r })} />
              ))}
            </Card>
          ))}
          {can('export') ? <Button icon="file-excel-box" title="এই মাসের সব হিসাব একসাথে (Excel)" onPress={() => download('reports/all.xlsx', 'সব হিসাব.xlsx', { from: monthStart(), to: today() })} /> : null}
        </>
      )}
    </Screen>
  );
}

const show = (value, type) => (type === 'money' ? money(value) : type === 'qty' || type === 'num' ? qty(value) : type === 'date' ? date(value) : String(value ?? ''));

export function Report({ navigation, route }) {
  const { report } = route.params;
  const statement = report.key.startsWith('statement_') ? report.key.split('_')[1] : null;
  const [preset, setPreset] = useState('month');
  const [range, setRange] = useState(PRESETS.month[1]);
  const [warehouse, setWarehouse] = useState('');
  const [party, setParty] = useState(null);
  const [limit, setLimit] = useState(50);
  const [from, to] = range;
  const params = { from, to, warehouse_id: warehouse, party_id: party?.id || '' };
  const { data, error, reload } = useLoad(async () => {
    const warehouses = await get('warehouses', {}, { quiet: true });
    const result = statement && !party ? null : await get(`reports/${report.key}`, params, { quiet: true });
    return { warehouses, result, stamp: JSON.stringify(params) };
  }, [report.key, from, to, warehouse, party?.id]);
  const result = data?.stamp === JSON.stringify(params) ? data.result : null;
  const save = (format) => download(`reports/${report.key}/${format}`, `${result.title}.${format}`, params);

  return (
    <Screen title={report.title} sub={`${date(from)} – ${date(to)}`} navigation={navigation} refresh={reload}
      footer={result && can('export') ? (
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <Button style={{ flex: 1 }} icon="file-pdf-box" title="PDF" onPress={() => save('pdf')} />
          <Button style={{ flex: 1 }} kind="soft" icon="file-excel-box" title="Excel" onPress={() => save('xlsx')} />
        </View>
      ) : null}>
      <Segments value={preset} onChange={(k) => { setPreset(k); setRange(PRESETS[k][1]()); }} options={Object.entries(PRESETS).map(([value, p]) => ({ value, label: p[0] }))} />
      <View style={{ flexDirection: 'row', gap: 8 }}>
        <View style={{ flex: 1 }}><DateField value={from} onChange={(d) => { setPreset(''); setRange([d, to]); }} /></View>
        <View style={{ flex: 1 }}><DateField value={to} onChange={(d) => { setPreset(''); setRange([from, d]); }} /></View>
      </View>
      {data?.warehouses?.length > 1 ? <Select value={warehouse} onChange={setWarehouse} options={[{ value: '', label: 'সব গুদাম' }, ...data.warehouses.map((w) => ({ value: w.id, label: w.name }))]} /> : null}
      {statement ? <PartyPicker type={statement} value={party} onChange={setParty} /> : null}

      {error ? <Problem error={error} retry={reload} /> : statement && !party ? <Empty text="উপরে নাম বাছুন" icon="account-search-outline" /> : !result ? <Loading /> : !result.rows.length ? <Empty text="এই সময়ে কোনো তথ্য নেই" /> : (
        <>
          {result.total ? (
            <Card style={{ backgroundColor: C.navy, borderColor: C.navy, gap: 2 }}>
              <T weight="700" color="#fff">মোট</T>
              {result.columns.map((c, i) => (['money', 'qty', 'num'].includes(c.type) && result.total[i] !== '' && result.total[i] !== null && result.total[i] !== undefined ? (
                <View key={i} style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <T color="#C9D4EA">{c.label}</T>
                  <T weight="700" color="#fff">{show(result.total[i], c.type)}</T>
                </View>
              ) : null))}
            </Card>
          ) : null}
          <T size={12.5} color={C.muted}>{result.rows.length}টি সারি</T>
          {result.rows.slice(0, limit).map((row, n) => (
            <Card key={n} style={{ paddingVertical: 9, gap: 0 }}>
              <T weight="700">{show(row[0], result.columns[0].type)}</T>
              {result.columns.slice(1).map((c, i) => <Line key={i} label={c.label} value={show(row[i + 1], c.type) || '—'} />)}
            </Card>
          ))}
          {result.rows.length > limit ? <Button kind="soft" title="আরও দেখুন" onPress={() => setLimit(limit + 100)} /> : null}
        </>
      )}
    </Screen>
  );
}
