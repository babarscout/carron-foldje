'use strict';
/**
 * CARRON FÖLDJE – A VILÁGTÉRKÉP GRAFIKÁJA
 *
 * WorldMap.ground  – a talaj, a tenger, a partok és a határvonalak (WebGL2, képpontonként számolva)
 * WorldMap.sprites – előre megfestett erdők, hegyek és városok (kis képek, hexánként egy)
 *
 * A játéklogika és a kamera az index.php [VILÁGTÉRKÉP] részében van; ez a fájl csak rajzol.
 * A színek a TALAJ SZÍNEI megjegyzésnél állíthatók.
 */
const WorldMap = (() => {
  // ---------------------------------------------------------------- Ismételhető véletlen
  const random = seed => () => { seed = (seed + 0x6D2B79F5) | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };

  /** Önmagába záródó, több léptékű zaj size×size méretben, 0..1 között. */
  function tileNoise(size, cells, octaves, seed) {
    const out = new Float32Array(size * size), rnd = random(seed);
    let amp = 1, total = 0;
    for (let o = 0; o < octaves; o++, cells *= 2, amp *= .55) {
      const grid = Float32Array.from({ length: cells * cells }, rnd), k = cells / size;
      total += amp;
      for (let y = 0; y < size; y++) {
        const gy = y * k, y0 = gy | 0, fy = gy - y0, sy = fy * fy * (3 - 2 * fy), a = y0 * cells, b = (y0 + 1) % cells * cells;
        for (let x = 0; x < size; x++) {
          const gx = x * k, x0 = gx | 0, fx = gx - x0, sx = fx * fx * (3 - 2 * fx), x1 = (x0 + 1) % cells;
          const top = grid[a + x0] + (grid[a + x1] - grid[a + x0]) * sx, low = grid[b + x0] + (grid[b + x1] - grid[b + x0]) * sx;
          out[y * size + x] += (top + (low - top) * sy) * amp;
        }
      }
    }
    for (let i = 0; i < out.length; i++) out[i] /= total;
    return out;
  }

  // ---------------------------------------------------------------- Hexaadatok a shadernek
  // Egy hexa helye a táblában: oszlop = q + floor(r/2), sor = r (eltolva). Négy bájt: terep, provincia, jelzők, part távolsága.
  const C0 = -70, R0 = -70, COLS = 290, ROWS = 281;
  const LAND = 1, DISCOVERED = 2, KNOWN = 4, FRONTIER = 8, GRID = 16;
  const TERRAIN_ID = { plains: 1, forest: 2, mountain: 3, garrison: 4 }, FARM = 5;
  const index = (q, r) => { const c = q + (r >> 1) - C0, w = r - R0; return c < 0 || w < 0 || c >= COLS || w >= ROWS ? -1 : w * COLS + c; };
  const AROUND = [[1, 0], [-1, 0], [0, 1], [0, -1], [1, -1], [-1, 1]];
  const base = new Uint8Array(COLS * ROWS * 4);

  /** coast: soronként a partvonal metszéspontjai; runs: soronként [első q, hossz, provincia]. */
  function load(coast, runs) {
    for (let w = 0; w < ROWS; w++) {
      const r = w + R0, edges = coast[r] || [];
      let n = 0;
      for (let c = 0; c < COLS; c++) {
        const q = c + C0 - (r >> 1), x = Math.sqrt(3) * (q - 50 + (r - 50) / 2);
        while (n < edges.length && edges[n] < x) n++;
        if (n % 2) base[(w * COLS + c) * 4 + 2] = LAND;
      }
      for (const [first, length, id] of runs[r] || []) for (let q = first; q < first + length; q++) { const i = index(q, r); if (i >= 0) base[i * 4 + 1] = id; }
    }
    // Hullámban terjedő távolság: a tenger mélysége és a rácsvonalak hatóköre.
    const spread = (seeds, limit, visit) => {
      const seen = new Uint8Array(COLS * ROWS); let wave = [];
      for (let i = 0; i < COLS * ROWS; i++) if (seeds(i)) { seen[i] = 1; wave.push(i); }
      for (let d = 1; d <= limit && wave.length; d++) {
        const next = [];
        for (const i of wave) {
          const r = (i / COLS | 0) + R0, q = i % COLS + C0 - (r >> 1);
          for (const [a, b] of AROUND) { const j = index(q + a, r + b); if (j >= 0 && !seen[j]) { seen[j] = 1; visit(j, d); next.push(j); } }
        }
        wave = next;
      }
    };
    for (let i = 0; i < COLS * ROWS; i++) if (!(base[i * 4 + 2] & LAND)) base[i * 4 + 3] = 255;
    spread(i => base[i * 4 + 2] & LAND, 12, (j, d) => { base[j * 4 + 3] = d * 20; });
    for (let i = 0; i < COLS * ROWS; i++) if (base[i * 4 + 1]) base[i * 4 + 2] |= GRID;
    spread(i => base[i * 4 + 1] > 0, 11, j => { if (!(base[j * 4 + 2] & LAND)) base[j * 4 + 2] |= GRID; });
  }
  const isLand = (q, r) => { const i = index(q, r); return i >= 0 && (base[i * 4 + 2] & LAND) > 0; };
  const province = (q, r) => { const i = index(q, r); return i < 0 ? 0 : base[i * 4 + 1]; };

  // ---------------------------------------------------------------- Talaj (WebGL2)
  const VERTEX = `#version 300 es
in vec2 a;void main(){gl_Position=vec4(a,0.,1.);}`;
  const FRAGMENT = `#version 300 es
precision highp float;precision highp int;
uniform sampler2D uMap,uNoise;
uniform vec2 uRes,uCam,uYaw,uHome;uniform float uDpr,uPx,uDist,uTilt,uLean,uLatScale;
out vec4 color;
const float S3=1.7320508;
const ivec2 AROUND[7]=ivec2[7](ivec2(0),ivec2(1,0),ivec2(-1,0),ivec2(0,1),ivec2(0,-1),ivec2(1,-1),ivec2(-1,1));
vec2 center(ivec2 h){return vec2(S3*(float(h.x)+float(h.y)*.5),1.5*float(h.y));}
ivec2 hexAt(vec2 p){float r=p.y/1.5,q=p.x/S3-r*.5;vec3 c=vec3(q,r,-q-r),k=floor(c+.5),d=abs(k-c);
 if(d.x>d.y&&d.x>d.z)k.x=-k.y-k.z;else if(d.y>d.z)k.y=-k.x-k.z;return ivec2(k.xy);}
ivec4 cell(ivec2 h){ivec2 t=ivec2(h.x+(h.y>>1)-(${C0}),h.y-(${R0}));t=clamp(t,ivec2(0),ivec2(${COLS - 1},${ROWS - 1}));return ivec4(texelFetch(uMap,t,0)*255.+.5);}
float weight(float d2){float w=max(0.,1.-d2*.25);return w*w*w;}
vec4 noise(vec2 p){return texture(uNoise,p);}
float line(float d,float w){return 1.-smoothstep(w-.6,w+.6,d);}
void main(){
 vec2 c=(gl_FragCoord.xy/uDpr-uRes*.5)*vec2(1.,-1.);
 float v=c.y*uDist/(uDist*uTilt+c.y*uLean),s=uDist/(uDist-v*uLean);
 vec2 g=uCam+vec2(c.x/s,v)/uPx;
 vec2 P=vec2(g.x*uYaw.x+g.y*uYaw.y,g.y*uYaw.x-g.x*uYaw.y)+uHome;
 float px=uPx*s,near=smoothstep(7.,22.,px);
 vec4 big=noise(g*.021),mid=noise(g*.083+.37),fine=noise(g*.37);
 // Hullámos szélű tereptípusok: a hexák határa elmosódik.
 vec2 W=P+(vec2(mid.r,mid.g)-.5)*1.15+(vec2(fine.g,fine.r)-.5)*.3;
 ivec2 h=hexAt(W);
 float land=0.,sum=0.,depth=0.,forest=0.,rock=0.,town=0.,farm=0.,seen=0.,known=0.,empire=0.,open=0.;
 for(int i=0;i<7;i++){ivec2 n=h+AROUND[i];ivec4 t=cell(n);vec2 e=W-center(n);float w=weight(dot(e,e));sum+=w;depth+=w*float(t.a);
  if((t.b&1)==0)continue;land+=w;
  if(t.r==2)forest+=w;else if(t.r==3)rock+=w;else if(t.r==4)town+=w;else if(t.r==5)farm+=w;
  if((t.b&2)!=0)seen+=w;if((t.b&4)!=0)known+=w;if((t.b&8)!=0)open+=w;if(t.g>0)empire+=w;}
 float inv=1./max(land,1e-4);land/=sum;depth/=sum*255.;
 forest*=inv;rock*=inv;town*=inv;farm*=inv;seen*=inv;known*=inv;empire*=inv;open*=inv;

 // Pontos (nem hullámos) mezők a határvonalakhoz.
 ivec2 hp=hexAt(P);ivec4 here=cell(hp);float own=0.,other=0.,foreign=0.,disc=0.,all=0.;
 for(int i=0;i<7;i++){ivec2 n=hp+AROUND[i];ivec4 t=cell(n);vec2 e=P-center(n);float w=weight(dot(e,e));all+=w;
  if((t.b&2)!=0)disc+=w;if((t.b&1)==0)continue;
  if(t.g==0)foreign+=w;else if(t.g==here.g)own+=w;else other+=w;}
 own/=all;other/=all;foreign/=all;disc/=all;

 // TALAJ SZÍNEI. Északon zöldebb, délen szárazabb, a sivatagban homok.
 float lat=47.-g.y*uLatScale,dry=smoothstep(43.,31.5,lat+(big.r-.5)*5.),sand=smoothstep(35.6,31.,lat+(big.g-.5)*4.);
 vec3 grass=mix(vec3(.27,.36,.12),vec3(.44,.47,.19),smoothstep(.3,.7,mid.r));
 grass=mix(grass,vec3(.50,.45,.25),smoothstep(.56,.78,big.g*.5+mid.g*.5)*.7);
 vec3 steppe=mix(vec3(.50,.47,.24),vec3(.62,.54,.32),mid.r);
 vec3 desert=mix(vec3(.72,.58,.37),vec3(.84,.71,.48),smoothstep(.3,.7,mid.g));
 vec3 soil=mix(mix(grass,steppe,dry*.85),desert,sand);
 soil=mix(soil,mix(vec3(.13,.20,.07),vec3(.20,.27,.10),mid.g),smoothstep(.25,.7,forest)*.9);
 soil=mix(soil,mix(mix(vec3(.33,.30,.24),vec3(.50,.46,.38),mid.r),desert*.86,sand*.6),smoothstep(.2,.75,rock)*.9);
 // Szántóföldek a városok körül.
 vec2 f=mat2(.89,.45,-.45,.89)*g*vec2(2.3,3.1);f.x+=floor(f.y)*.37;vec2 id=floor(f),ff=fract(f);float pick=fract(sin(dot(id,vec2(12.98,78.23)))*43758.5);
 vec3 plot=pick<.3?vec3(.25,.37,.10):pick<.55?vec3(.67,.55,.23):pick<.78?vec3(.38,.44,.15):vec3(.41,.30,.17);
 plot*=.92+.14*sin(ff.y*31.)*smoothstep(24.,60.,px);plot*=mix(.62,1.,smoothstep(0.,.07,min(min(ff.x,1.-ff.x),min(ff.y,1.-ff.y))));
 soil=mix(soil,plot,smoothstep(.42,.6,farm+(fine.r-.5)*.3)*.88);
 soil=mix(soil,mix(vec3(.46,.38,.25),vec3(.56,.48,.33),fine.g),smoothstep(.3,.75,town)*.85);
 // Domborzat: a zaj lejtői világosak vagy árnyékosak.
 float relief=(noise(g*.083+.37+vec2(.006,.009)).r-mid.r)*4.5+(noise(g*.37+vec2(.012,.018)).r-fine.r)*2.2*near;
 soil*=clamp(1.-relief*(.55+rock*.9),.55,1.5)*(.86+.28*mix(.5,fine.b,near));

 // Felderítetlen táj: fakó, felhős pára alatt. A birodalmon kívül sötét, idegen föld.
 float haze=smoothstep(.25,.8,noise(g*.034+.11).r*.65+mid.b*.35),dim=1.-smoothstep(.25,.75,seen);
 float gray=dot(soil,vec3(.3,.55,.15));
 vec3 misty=mix(mix(vec3(gray),soil,.72)*.86,vec3(.66,.69,.67),.07+.26*haze);
 misty=mix(misty,soil*.9,open*.35+known*.25);
 vec3 wild=mix(vec3(gray),soil,.25)*vec3(.36,.37,.40);
 soil=mix(soil,mix(wild,misty,smoothstep(.35,.65,empire)),dim);

 // Tenger: a parttól kifelé mélyül.
 float shore=land+(fine.r-.5)*.14*near;
 vec3 water=mix(vec3(.15,.38,.42),vec3(.085,.25,.35),smoothstep(.42,.10,shore));
 water=mix(water,vec3(.045,.145,.24),smoothstep(.04,.42,depth+(big.r-.5)*.12));
 float wave=noise(g*vec2(.30,.62)+mid.rg*.18).b;water*=.90+.2*wave;water+=vec3(.10,.12,.12)*smoothstep(.70,.86,wave)*near*.6;
 water+=vec3(.20,.22,.20)*smoothstep(.40,.485,shore)*(.35+.65*fine.g)*near;
 vec3 beach=mix(vec3(.66,.58,.41),vec3(.78,.70,.52),fine.g)*(1.-dim*.32)*mix(.5,1.,smoothstep(.3,.7,empire));
 float edge=clamp(1.2/px,.012,.2);
 vec3 col=mix(water,mix(beach,soil,smoothstep(.53,.63,shore+(mid.g-.5)*.05)),smoothstep(.5-edge,.5+edge,shore));
 float solid=smoothstep(.48,.54,shore);

 // Provinciák: távolról enyhe saját árnyalat, közelről krémszínű határvonal.
 if(here.g>0){float a=float(here.g)*2.399;vec3 tint=.5+.5*cos(a+vec3(0.,2.1,4.2));col=mix(col,col*(.55+tint*.95),solid*.30*(1.-smoothstep(5.,26.,px)));}
 // Rácsvonalak
 vec2 q=abs(P-center(hp));float rim=S3*.5-max(q.x,q.x*.5+q.y*S3*.5);
 if((here.b&16)!=0)col=mix(col,vec3(.86,.90,.84),line(rim*px,.75)*mix(.17,.25,solid)*smoothstep(6.,16.,px));
 float pw=mix(1.,1.7,near);
 if(other>.02&&here.g>0){float d=abs(own-other)*px*.72;col=mix(col,vec3(.10,.07,.04),line(d,pw+1.3)*.55*solid);col=mix(col,vec3(.97,.90,.68),line(d,pw)*.88*solid);}
 // A birodalom határa: bíbor sáv arany szegéllyel.
 if(foreign>.02&&own+other>.02){float d=(own+other-foreign)*px*.72;col=mix(col,vec3(.93,.74,.33),line(abs(d),pw+1.6)*solid);col=mix(col,vec3(.47,.10,.27),line(abs(d-pw*.5),pw)*solid);}
 // A felfedezett terület íves, piros-sárga határa.
 if(disc>.01&&disc<.99){float d=(disc-.5)*px*1.25;col=mix(col,vec3(.98,.83,.32),line(abs(d+1.),2.3));col=mix(col,vec3(.72,.13,.07),line(abs(d-1.1),1.9));}
 // Távlati pára felül, enyhe sötétedés a széleken.
 float up=gl_FragCoord.y/uDpr/uRes.y;col=mix(col,vec3(.55,.64,.70),smoothstep(.55,1.05,up)*.26);
 vec2 e=c/uRes;col*=1.-dot(e,e)*.42;
 color=vec4(pow(col,vec3(.93)),1.);
}`;

  const ground = (() => {
    const canvas = document.createElement('canvas');
    canvas.className = 'map-ground';
    let gl = null, at = {}, texture = null, failed = false;
    canvas.addEventListener('webglcontextlost', () => { gl = null; failed = true; });
    function start() {
      if (gl || failed) return !!gl;
      try {
        const x = canvas.getContext('webgl2', { alpha: false, antialias: false, depth: false });
        if (!x) throw new Error('nincs WebGL2');
        const shader = (type, source) => { const s = x.createShader(type); x.shaderSource(s, source); x.compileShader(s); if (!x.getShaderParameter(s, x.COMPILE_STATUS)) throw new Error(x.getShaderInfoLog(s)); return s; };
        const program = x.createProgram();
        x.attachShader(program, shader(x.VERTEX_SHADER, VERTEX)); x.attachShader(program, shader(x.FRAGMENT_SHADER, FRAGMENT));
        x.linkProgram(program);
        if (!x.getProgramParameter(program, x.LINK_STATUS)) throw new Error(x.getProgramInfoLog(program));
        x.useProgram(program);
        x.bindBuffer(x.ARRAY_BUFFER, x.createBuffer()); x.bufferData(x.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), x.STATIC_DRAW);
        const a = x.getAttribLocation(program, 'a'); x.enableVertexAttribArray(a); x.vertexAttribPointer(a, 2, x.FLOAT, false, 0, 0);
        for (const n of ['uMap', 'uNoise', 'uRes', 'uCam', 'uYaw', 'uHome', 'uDpr', 'uPx', 'uDist', 'uTilt', 'uLean', 'uLatScale']) at[n] = x.getUniformLocation(program, n);
        // Zajtextúra: R lassú, G közepes, B szemcsés.
        const N = 512, r = tileNoise(N, 8, 6, 11), g = tileNoise(N, 8, 6, 47), b = tileNoise(N, 32, 4, 83), pixels = new Uint8Array(N * N * 4), stretch = v => Math.max(0, Math.min(255, (v - .5) * 1.7 * 255 + 128));
        for (let i = 0; i < N * N; i++) { pixels[i * 4] = stretch(r[i]); pixels[i * 4 + 1] = stretch(g[i]); pixels[i * 4 + 2] = stretch(b[i]); pixels[i * 4 + 3] = 255; }
        x.activeTexture(x.TEXTURE1); x.bindTexture(x.TEXTURE_2D, x.createTexture());
        x.texImage2D(x.TEXTURE_2D, 0, x.RGBA8, N, N, 0, x.RGBA, x.UNSIGNED_BYTE, pixels); x.generateMipmap(x.TEXTURE_2D);
        x.texParameteri(x.TEXTURE_2D, x.TEXTURE_MIN_FILTER, x.LINEAR_MIPMAP_LINEAR);
        x.activeTexture(x.TEXTURE0); texture = x.createTexture(); x.bindTexture(x.TEXTURE_2D, texture);
        x.texParameteri(x.TEXTURE_2D, x.TEXTURE_MIN_FILTER, x.NEAREST); x.texParameteri(x.TEXTURE_2D, x.TEXTURE_MAG_FILTER, x.NEAREST);
        x.texParameteri(x.TEXTURE_2D, x.TEXTURE_WRAP_S, x.CLAMP_TO_EDGE); x.texParameteri(x.TEXTURE_2D, x.TEXTURE_WRAP_T, x.CLAMP_TO_EDGE);
        x.uniform1i(at.uMap, 0); x.uniform1i(at.uNoise, 1);
        gl = x;
      } catch (error) { failed = true; console.warn('A térkép egyszerűsített nézetben indul:', error.message); }
      return !!gl;
    }
    /** A játékos tudása: cells = ismert hexák, frontier = felderíthető kulcsok ("q,r"). */
    function update(cells, frontier) {
      if (!start()) return false;
      const data = base.slice(), towns = [];
      for (const c of cells) {
        const q = +c.q, r = +c.r, i = index(q, r); if (i < 0) continue;
        data[i * 4] = TERRAIN_ID[c.terrain] || 1;
        data[i * 4 + 2] |= KNOWN | (+c.discovered === 1 ? DISCOVERED | LAND : 0);
        if (c.terrain === 'garrison' && +c.discovered === 1) towns.push([q, r]);
      }
      for (const [q, r] of towns) for (const [a, b] of AROUND) { const i = index(q + a, r + b); if (i >= 0 && data[i * 4] === 1 && data[i * 4 + 2] & DISCOVERED && (q * 7 + r * 5 + a * 3 + b) % 3) data[i * 4] = FARM; }
      for (const key of frontier) { const [q, r] = key.split(',').map(Number), i = index(q, r); if (i >= 0) data[i * 4 + 2] |= FRONTIER; }
      gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, texture);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA8, COLS, ROWS, 0, gl.RGBA, gl.UNSIGNED_BYTE, data);
      return true;
    }
    /** v: { width, height, dpr, x, y (hexaoldalban), px (képpont/hexaoldal), dist, tilt, lean, cos, sin, home: [x, y], latScale } */
    function draw(v) {
      if (!gl) return false;
      const w = Math.round(v.width * v.dpr), h = Math.round(v.height * v.dpr);
      if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; }
      gl.viewport(0, 0, w, h);
      gl.uniform2f(at.uRes, v.width, v.height); gl.uniform1f(at.uDpr, v.dpr); gl.uniform2f(at.uCam, v.x, v.y); gl.uniform1f(at.uPx, v.px);
      gl.uniform1f(at.uDist, v.dist); gl.uniform1f(at.uTilt, v.tilt); gl.uniform1f(at.uLean, v.lean); gl.uniform2f(at.uYaw, v.cos, v.sin);
      gl.uniform2f(at.uHome, v.home[0], v.home[1]); gl.uniform1f(at.uLatScale, v.latScale);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
      return true;
    }
    return { canvas, update, draw };
  })();

  // ---------------------------------------------------------------- Erdők, hegyek, városok
  // Minden kép 256×256-os, közepe a hexa közepe, a hexa sugara benne 100 képpont. Kicsinyített másolatok adják a távoli nézetet.
  const SIZE = 256, UNIT = 100, TILT = .72;
  const board = () => { const c = document.createElement('canvas'); c.width = c.height = SIZE; return c; };
  function tree(ctx, x, y, size, rnd, dry) {
    ctx.fillStyle = 'rgba(12,16,6,.34)'; ctx.beginPath(); ctx.ellipse(x + size * .4, y + size * .08, size * .72, size * .3, 0, 0, 7); ctx.fill();
    const hue = (dry ? 68 : 92) + rnd() * 20, sat = 30 + rnd() * 14, light = 15 + rnd() * 8, top = y - size * .8;
    for (let i = 0; i < 9; i++) {
      const a = rnd() * 6.28, d = Math.sqrt(rnd()) * size * .42, bx = x + Math.cos(a) * d, by = top + Math.sin(a) * d * 1.05, lift = (top - by - (bx - x) * .7) / size;
      ctx.fillStyle = `hsl(${hue} ${sat}% ${light + 4 + lift * 17}%)`; ctx.beginPath(); ctx.arc(bx, by, size * (.24 + rnd() * .14), 0, 7); ctx.fill();
    }
    for (let i = 0; i < 7; i++) { const a = rnd() * 6.28, d = rnd() * size * .4; ctx.fillStyle = `hsla(${hue - 14} ${sat + 8}% ${light + 25}% / .55)`; ctx.beginPath(); ctx.arc(x - size * .16 + Math.cos(a) * d, top - size * .2 + Math.sin(a) * d * .7, size * .075, 0, 7); ctx.fill(); }
  }
  function grove(count, seed, spread, size) {
    const c = board(), ctx = c.getContext('2d'), rnd = random(seed), spots = [];
    for (let tries = 0; spots.length < count && tries < count * 40; tries++) {
      const a = rnd() * 6.28, d = Math.sqrt(rnd()) * spread * UNIT, x = Math.cos(a) * d, y = Math.sin(a) * d * TILT;
      if (spots.every(p => Math.hypot(p[0] - x, (p[1] - y) / TILT) > size * .62)) spots.push([x, y]);
    }
    spots.sort((a, b) => a[1] - b[1]);
    for (const [x, y] of spots) tree(ctx, SIZE / 2 + x, SIZE / 2 + y + size * .35, size * (.8 + rnd() * .4), rnd, false);
    return c;
  }
  /** Hegy: valódi magasságmezőből, hátulról előre festve, napfénnyel balról. */
  function peaks(seed) {
    const c = board(), ctx = c.getContext('2d'), image = ctx.createImageData(SIZE, SIZE), px = image.data, rnd = random(seed);
    const N = 256, rough = tileNoise(N, 5, 6, seed * 7 + 3), ridge = tileNoise(N, 3, 5, seed * 13 + 5), H = new Float32Array(N * N);
    const tops = Array.from({ length: 7 }, (_, i) => { const a = i * 2.4 + rnd(), d = i ? .38 + rnd() * .34 : .08; return [Math.cos(a) * d, Math.sin(a) * d, i ? .42 + rnd() * .38 : 1, .34 + rnd() * .2]; });
    for (let j = 0; j < N; j++) for (let i = 0; i < N; i++) {
      const x = (i - 128) / UNIT, y = (j - 128) / UNIT, k = j * N + i, r = 1 - Math.abs(ridge[k] * 2 - 1) * 1.7;
      let h = 0; for (const [a, b, t, w] of tops) h = Math.max(h, t * Math.max(0, 1 - Math.hypot(x - a, y - b) / (w + .18)));
      const rim = Math.max(0, Math.min(1, (1.08 - Math.hypot(x, y) + (rough[k] - .5) * .5) * 2.4));
      H[k] = Math.max(0, h * (.55 + .55 * r) + (rough[k] - .5) * .55 * Math.min(1, h * 2.2)) * rim * 92;
    }
    for (let j = 1; j < N - 1; j++) for (let i = 1; i < N - 1; i++) {
      const k = j * N + i, h = H[k]; if (h < .8) continue;
      const dx = H[k + 1] - H[k - 1], dy = H[k + N] - H[k - N], lit = Math.max(.46, Math.min(1.42, 1 + (dx * .20 - dy * .05) / Math.sqrt(1 + (dx * dx + dy * dy) * .10)));
      const snow = Math.max(0, Math.min(1, (h - 50 + (rough[k] - .5) * 46) / 9)), low = Math.max(0, 1 - h / 26), g = rough[k] * 34;
      const R = (112 + g) * (1 - low) + 98 * low, G = (104 + g) * (1 - low) + 98 * low, B = (92 + g * .9) * (1 - low) + 60 * low;
      const base = Math.round(128 + (j - 128) * TILT), top = Math.round(base - h * .9), alpha = Math.min(255, h * 22);
      for (let y = Math.max(0, top); y <= Math.min(SIZE - 1, base); y++) {
        const o = (y * SIZE + i) * 4;
        px[o] = Math.min(255, (R + (238 - R) * snow) * lit); px[o + 1] = Math.min(255, (G + (242 - G) * snow) * lit); px[o + 2] = Math.min(255, (B + (248 - B) * snow) * (lit * .93 + .07)); px[o + 3] = Math.max(px[o + 3], alpha);
      }
    }
    ctx.putImageData(image, 0, 0);
    return c;
  }
  function house(ctx, x, y, w, d, h, rnd) {
    // Szemből és kissé jobbról látszó épület, terrakotta nyeregtetővel.
    const sx = w * .30, sy = -d * .5, wall = 196 + rnd() * 34, roof = 10 + rnd() * 10, peak = h * .62;
    const face = (color, ...p) => { ctx.fillStyle = color; ctx.beginPath(); p.forEach(([a, b]) => ctx.lineTo(x + a, y + b)); ctx.closePath(); ctx.fill(); };
    face('rgba(20,14,6,.35)', [0, 1], [w, 1], [w + sx + h * .5, sy + 2], [sx + h * .3, sy]);
    face(`rgb(${wall} ${wall - 16} ${wall - 46})`, [0, 0], [w, 0], [w, -h], [0, -h]);
    face(`rgb(${wall - 62} ${wall - 76} ${wall - 98})`, [w, 0], [w + sx, sy], [w + sx, sy - h], [w + sx * .5, sy * .5 - h - peak], [w, -h]);
    face(`hsl(${roof} 48% 43%)`, [-1.5, -h + 1], [w + .5, -h + 1], [w + sx * .5, sy * .5 - h - peak], [sx * .5 - 1.5, sy * .5 - h - peak]);
    face(`hsl(${roof} 46% 28%)`, [sx * .5 - 1.5, sy * .5 - h - peak], [w + sx * .5, sy * .5 - h - peak], [w + sx, sy - h], [sx, sy - h]);
    ctx.fillStyle = 'rgba(40,24,12,.7)'; ctx.fillRect(x + w * .42, y - h * .55, w * .18, h * .55);
  }
  function town(seed) {
    const c = board(), ctx = c.getContext('2d'), rnd = random(seed), spots = [];
    ctx.translate(SIZE / 2, SIZE / 2);
    for (let row = -3; row <= 3; row++) for (let k = -3; k <= 3; k++) {
      const x = k * 23 + (row % 2) * 10 + (rnd() - .5) * 7, y = row * 17 + (rnd() - .5) * 5;
      if (Math.hypot(x, y / TILT) < 72 && rnd() > .12) spots.push([x, y]);
    }
    // Városfal: a hátsó íve a házak mögé, az elülső eléjük kerül.
    const wall = (from, to) => { for (let a = from; a < to; a += .035) { const x = Math.cos(a) * 88, y = Math.sin(a) * 88 * TILT; ctx.fillStyle = Math.sin(a) > 0 ? '#a99a7c' : '#83765d'; ctx.fillRect(x - 2.5, y - 13, 6, 13); ctx.fillStyle = '#cdbf9f'; ctx.fillRect(x - 2.5, y - 15, 3.4, 3.4); } for (let a = from; a < to - .1; a += Math.PI / 4) { const x = Math.cos(a) * 88, y = Math.sin(a) * 88 * TILT; ctx.fillStyle = '#b7a988'; ctx.fillRect(x - 6, y - 23, 12, 24); ctx.fillStyle = '#7d705a'; ctx.fillRect(x + 2, y - 23, 4, 24); ctx.fillStyle = '#9c4a2c'; ctx.beginPath(); ctx.moveTo(x - 8, y - 22); ctx.lineTo(x, y - 34); ctx.lineTo(x + 8, y - 22); ctx.fill(); } };
    wall(Math.PI, Math.PI * 2);
    for (const [x, y] of spots) { const big = Math.hypot(x, y) < 16; house(ctx, x - 9, y + 5, big ? 25 : 14 + rnd() * 7, 12, big ? 15 : 7 + rnd() * 5, rnd); }
    wall(0, Math.PI);
    ctx.fillStyle = '#4a3018'; ctx.fillRect(-1, -64, 2.4, 44); ctx.fillStyle = '#a8231c'; ctx.beginPath(); ctx.moveTo(1.4, -64); ctx.lineTo(25, -58); ctx.lineTo(1.4, -50); ctx.fill();
    return c;
  }
  /** Négyszögletű facölöpös tábor, elölről és felülről nézve: sarokbástyák, kapu, barakkok, vezéri sátor. */
  function fort(seed) {
    const c = board(), ctx = c.getContext('2d'), rnd = random(seed);
    ctx.translate(SIZE / 2, SIZE / 2 + 6);
    const A = [-60, -48], B = [60, -48], C = [84, 40], D = [-84, 40];
    const quad = (color, ...p) => { ctx.fillStyle = color; ctx.beginPath(); p.forEach(([x, y]) => ctx.lineTo(x, y)); ctx.closePath(); ctx.fill(); };
    // Árok és árnyék, majd a döngölt udvar a kapuhoz vezető úttal.
    quad('rgba(24,17,8,.32)', [-68, -52], [72, -52], [98, 52], [-92, 52]);
    quad('#8d7449', A, B, C, D); quad('#a88b5a', [-54, -42], [54, -42], [74, 34], [-74, 34]);
    quad('#c0a26d', [-7, -20], [7, -20], [11, 40], [-11, 40]); quad('#c0a26d', [-62, 2], [62, 2], [64, 11], [-64, 11]);
    const stakes = ([x1, y1], [x2, y2], tall, dark) => {
      const n = Math.round(Math.hypot(x2 - x1, y2 - y1) / 4.6);
      for (let i = 0; i <= n; i++) {
        const t = i / n, x = x1 + (x2 - x1) * t, y = y1 + (y2 - y1) * t, h = tall * (.93 + rnd() * .14), k = 92 + rnd() * 26 - dark;
        ctx.fillStyle = `rgb(${k} ${k * .70} ${k * .56})`; ctx.beginPath(); ctx.moveTo(x - 2.5, y); ctx.lineTo(x - 2.5, y - h + 3); ctx.lineTo(x, y - h - 1); ctx.lineTo(x + 2.5, y - h + 3); ctx.lineTo(x + 2.5, y); ctx.fill();
        ctx.fillStyle = `rgb(${k * .55} ${k * .38} ${k * .30})`; ctx.fillRect(x + 1.1, y - h + 3, 1.5, h - 3);
        ctx.fillStyle = `rgb(${k * 1.45} ${k * 1.12} ${k * .88})`; ctx.fillRect(x - 1.6, y - h + 1.5, 2, 2);
      }
    };
    const tower = ([x, y], s) => {
      const w = 9 * s, h = 27 * s;
      ctx.fillStyle = '#6b4425'; ctx.fillRect(x - w, y - h, w * 2, h + 2); ctx.fillStyle = '#4b2e18'; ctx.fillRect(x + w * .35, y - h, w * .65, h + 2);
      ctx.strokeStyle = '#8f6236'; ctx.lineWidth = 1.6 * s; ctx.beginPath(); ctx.moveTo(x - w, y - h * .55); ctx.lineTo(x + w * .35, y); ctx.moveTo(x + w * .35, y - h * .55); ctx.lineTo(x - w, y); ctx.stroke();
      ctx.fillStyle = '#a8743f'; ctx.fillRect(x - w * 1.22, y - h - 5 * s, w * 2.44, 6 * s); ctx.fillStyle = '#2a1a0d'; ctx.fillRect(x - w * .6, y - h - 4 * s, w * 1.2, 3 * s);
      quad('#9a5a2c', [x - w * 1.45, y - h - 4 * s], [x + w * .5, y - h - 4 * s], [x, y - h - 20 * s]); quad('#653617', [x + w * .5, y - h - 4 * s], [x + w * 1.45, y - h - 6 * s], [x, y - h - 20 * s]);
    };
    stakes(A, B, 17, 14); tower(A, .8); tower(B, .8);
    // Barakkok két sorban, középen a vezéri sátor.
    for (const [x, y] of [[-46, -16], [22, -16], [-54, 26], [28, 26]]) house(ctx, x, y, 25 + rnd() * 3, 13, 8, rnd);
    quad('#e6dcc0', [-13, -15], [2, -15], [2, -25], [-5.5, -36], [-13, -25]); quad('#b9aa85', [2, -15], [13, -20], [13, -29], [5, -39], [-5.5, -36], [2, -25]); quad('#7a2a20', [-8, -15], [-3, -15], [-5.5, -27]);
    ctx.fillStyle = '#4a3018'; ctx.fillRect(4, -66, 2.2, 28); quad('#b3261d', [6, -66], [25, -62], [6, -54]);
    stakes(A, D, 20, 22); stakes(B, C, 20, 6);
    stakes(D, [-14, 40], 22, 0); stakes([14, 40], C, 22, 0);
    // Kapu két oszloppal.
    ctx.fillStyle = '#7d4f28'; ctx.fillRect(-13, 20, 26, 21); ctx.fillStyle = '#5b3518'; for (let i = -10; i < 13; i += 5) ctx.fillRect(i, 20, 1.3, 21); ctx.fillStyle = '#a8743f'; ctx.fillRect(-13, 24, 26, 2.4); ctx.fillRect(-13, 34, 26, 2.4); ctx.fillStyle = '#8a5a30'; ctx.fillRect(-18, 9, 6, 33); ctx.fillRect(12, 9, 6, 33); ctx.fillStyle = '#c08a50'; ctx.fillRect(-19, 7, 8, 4); ctx.fillRect(11, 7, 8, 4);
    tower(D, 1); tower(C, 1);
    return c;
  }
  /** Róma: a sűrű városképre a Colosseum, egy oszlopos templom és a bíbor zászlók kerülnek. */
  function capital(seed) {
    const c = town(seed), ctx = c.getContext('2d'), marble = '#efe6d2', shade = '#b8ab91';
    ctx.setTransform(1, 0, 0, 1, SIZE / 2, SIZE / 2);
    const box = (color, x, y, w, h) => { ctx.fillStyle = color; ctx.fillRect(x, y, w, h); };
    const oval = (color, x, y, a, b) => { ctx.fillStyle = color; ctx.beginPath(); ctx.ellipse(x, y, a, b, 0, 0, 7); ctx.fill(); };
    oval('rgba(20,14,6,.4)', 34, 24, 36, 18); oval(shade, 30, 20, 32, 18); box(shade, -2, 2, 64, 18); oval(marble, 30, 2, 32, 18); oval('#8c7a58', 30, 3, 24, 12.5); oval('#cdb07a', 30, 5, 17, 8);
    for (let row = 0; row < 2; row++) for (let a = .12; a < Math.PI; a += .235) { const x = 30 + Math.cos(a) * 31, y = 9 + row * 9 + Math.sin(a) * 17; box('#5d5039', x - 1.5, y - 3, 3, 5.5); }
    box('rgba(20,14,6,.4)', -58, 2, 50, 6); box(shade, -60, -4, 46, 7); box(marble, -60, -7, 46, 4); box('#7d705a', -56, -27, 38, 20); for (let x = -56; x <= -21; x += 6.6) box(marble, x, -28, 3.4, 21);
    box(marble, -60, -32, 46, 5); ctx.fillStyle = '#b5502f'; ctx.beginPath(); ctx.moveTo(-62, -32); ctx.lineTo(-37, -46); ctx.lineTo(-12, -32); ctx.fill(); ctx.fillStyle = marble; ctx.beginPath(); ctx.moveTo(-54, -33); ctx.lineTo(-37, -42.5); ctx.lineTo(-20, -33); ctx.fill();
    for (const [x, y] of [[-78, -34], [74, -36], [0, -76]]) { box('#4a3018', x, y - 26, 2.4, 30); ctx.fillStyle = '#7c1f5a'; ctx.beginPath(); ctx.moveTo(x + 2, y - 26); ctx.lineTo(x + 24, y - 21); ctx.lineTo(x + 2, y - 13); ctx.fill(); box('#f0c65a', x - 1, y - 30, 4.4, 4.4); }
    return c;
  }
  let sheet = null;
  function sprites() {
    if (sheet) return sheet;
    const chain = image => { const all = [image]; for (let s = SIZE / 2; s >= 16; s /= 2) { const c = document.createElement('canvas'); c.width = c.height = s; const x = c.getContext('2d'); x.imageSmoothingQuality = 'high'; x.drawImage(all[all.length - 1], 0, 0, s, s); all.push(c); } return all; };
    sheet = {
      forest: [1, 2, 3, 4].map(n => chain(grove(58, n * 101, .93, 17))),
      plains: [1, 2, 3, 4, 5].map(n => chain(grove(n, n * 57, .7, 14))),
      mountain: [1, 2, 3, 4].map(n => chain(peaks(n * 31))),
      garrison: [1, 2, 3].map(n => chain(fort(n * 71))),
      city: [1, 2, 3].map(n => chain(town(n * 71))),
      capital: [chain(capital(5))],
    };
    return sheet;
  }
  /** Egy hexa figurája a képernyőn; radius a hexa oldala képpontban. */
  function sprite(ctx, terrain, x, y, radius, q, r, dpr) {
    const list = sprites()[terrain]; if (!list) return;
    const pick = Math.abs(Math.imul(q, 73856093) ^ Math.imul(r, 19349663)) >>> 3, chain = list[pick % list.length], size = radius * SIZE / UNIT;
    let level = 0; while (level < chain.length - 1 && chain[level].width >= size * dpr * 2) level++;
    ctx.drawImage(chain[level], x - size / 2, y - size / 2, size, size);
  }

  return { load, isLand, province, ground, sprite };
})();
