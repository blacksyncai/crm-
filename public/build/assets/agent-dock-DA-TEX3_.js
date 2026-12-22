import{r as y,j as e,c as Ot}from"./index-Bk8vT4bD.js";import{u as Ut,A as Dt,m as st,a as It,b as $e}from"./arrow-up-CPkB0FwZ.js";import{S as Bt}from"./sparkles-CvoYp9px.js";import{c as le,X as St,C as rt,M as qt}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const kt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};kt.node;const Wt=le(kt),At={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};At.node;const Yt=le(At),Tt={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};Tt.node;const Gt=le(Tt),jt={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};jt.node;const Kt=le(jt),Et={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Et.node;const Xt=le(Et),Rt={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Rt.node;const Vt=le(Rt),Ct={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};Ct.node;const Jt=le(Ct);function Ht(t){let s=t;return()=>{s=s+1831565813|0;let d=Math.imul(s^s>>>15,1|s);return d=d+Math.imul(d^d>>>7,61|d)^d,((d^d>>>14)>>>0)/4294967296}}const $t=t=>Math.min(1,Math.max(0,t));function Qe(t,s,d){const p=$t((d-t)/(s-t));return p*p*(3-2*p)}function Le(t,s,d){const p=Math.max(d-Math.abs(t-s),0)/d;return Math.max(t,s)+p*p*d*.25}function Pt(t){const s=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/s,t[1]/s,t[2]/s]}function zt(t,s){const d=new Float32Array(t*3),p=new Float32Array(t*3);for(let x=0;x<t;x++){const[R,b]=s(x);d.set(R,x*3),p.set(b,x*3)}return{pos:d,nor:p}}const Ne=1,Qt=-1.1,ve=.05,Ze=.16,ge=-.1;function he(t){const s=(t-.5)/.5;let d=0,p=0;if(Math.abs(s)<1){const b=Math.sqrt(1-s*s);d=.37*b*(1+.3*s),p=.42*b*(1+.2*s)}let x=0,R=0;if(t<.3){const b=Ze+(ge-t)*1.9;x=-Le(-Le(Ze,b,.16),-1,.3),R=Ze+.14*Qe(ge,ge-.5,t)}return{rx:Le(d,x,.03),rz:Le(p,R,.03),cz:-.03+.07*Qe(-.1,.25,t),n:2+.6*Qe(ge-.05,ge-.55,t)}}function ye(t,s){const{rx:d,rz:p,cz:x,n:R}=he(t),b=Math.cos(s),n=Math.sin(s),A=2/R;return[d*Math.sign(b)*Math.abs(b)**A,t,x+p*Math.sign(n)*Math.abs(n)**A]}function Zt(t){const s=Ht(7),d=600,p=(Ne-Qt)/d,x=new Float32Array(d);let R=0;for(let n=0;n<d;n++){const A=he(Ne-n*p),j=he(Ne-(n+1)*p),f=A.rx+A.rz+j.rx+j.rz,T=Math.hypot(p,(j.rx+j.rz-A.rx-A.rz)/2);R+=f*T,x[n]=R}const b=.004;return zt(t,()=>{const n=s()*R;let A=0,j=d-1;for(;A<j;){const B=A+j>>1;x[B]<n?A=B+1:j=B}const f=Ne-(A+s())*p,{rx:T,rz:m}=he(f),M=Math.max(T,m)||1;let v=0;for(let B=0;B<12;B++){v=s()*Math.PI*2;const ae=Math.hypot(T*Math.sin(v),m*Math.cos(v));if(s()*M<=ae)break}const H=ye(f,v),O=ye(f,v+b),g=ye(f,v-b),F=ye(f+b,v),l=ye(f-b,v),h=[O[0]-g[0],O[1]-g[1],O[2]-g[2]],c=[F[0]-l[0],F[1]-l[1],F[2]-l[2]];let S=Pt([h[1]*c[2]-h[2]*c[1],h[2]*c[0]-h[0]*c[2],h[0]*c[1]-h[1]*c[0]]);return H[0]*S[0]+(Math.max(0,f-.5)+.05)*S[1]+(H[2]-he(f).cz)*S[2]<0&&(S=[-S[0],-S[1],-S[2]]),H[1]+=ve,[H,S]})}const ne={x:.15,y:ve+.47,halfWidth:.066,halfHeight:.02};function en(t){const s=Ht(83);return zt(t,d=>{const p=d%2===0?1:-1;let x=0,R=0;do x=s()*2-1,R=s()*2-1;while(Math.abs(R)>(1-x*x)**.7);const b=p*(ne.x+x*ne.halfWidth),n=ne.y+R*ne.halfHeight+.012*x,{rx:A,rz:j,cz:f,n:T}=he(n-ve),M=(1-Math.min(.999,Math.abs(b)/A)**T)**(1/T),v=f+j*M+.006;return[[b,n,v],Pt([b/(A*A),0,j*M/(j*j)])]})}const tn=-.72,nn=1,an=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${ve.toFixed(3)};
const float HUG_CUT = ${tn.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${ne.x.toFixed(3)}, ${ne.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${ne.halfWidth.toFixed(3)}, ${ne.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,on=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,lt={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},ct={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},ut={yaw:0,pitch:0,roll:0,follow:1};function dt(t,s,d){const p=t.createShader(s);return p?(t.shaderSource(p,d),t.compileShader(p),t.getShaderParameter(p,t.COMPILE_STATUS)?p:null):null}const de=(t,s,d)=>Math.min(d,Math.max(s,t));function sn(t,{reduced:s,pointer:d,level:p,rig:x,mouth:R,density:b}){const n=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!n)return null;const A=dt(n,n.VERTEX_SHADER,an),j=dt(n,n.FRAGMENT_SHADER,on),f=n.createProgram();if(!A||!j||!f||(n.attachShader(f,A),n.attachShader(f,j),n.linkProgram(f),!n.getProgramParameter(f,n.LINK_STATUS)))return null;n.useProgram(f);const T=b??(window.innerWidth<640?3e4:7e4),m=2400,M=18e3,v=3600,H=5e3,O=2*(v+H),g=T+m+M+O,F=T+m+M,l=Zt(T),h=en(m),c={pos:new Float32Array(g*3),nor:new Float32Array(g*3)};c.pos.set(l.pos),c.pos.set(h.pos,T*3),c.nor.set(l.nor),c.nor.set(h.nor,T*3);for(let o=T+m;o<F;o++)c.pos[o*3+1]=ve+.86,c.nor[o*3+1]=1;const S=new Float32Array(g);S.fill(1,T,T+m),S.fill(2,T+m,F);const I=new Float32Array(g*3);for(let o=0;o<2;o++){const k=F+o*(v+H);for(let L=0;L<v+H;L++){const E=k+L,D=L>=v;S[E]=D?4:3,I[E*3]=D?(L-v+Math.random())/H:Math.random(),I[E*3+1]=Math.random(),I[E*3+2]=o;const N=Math.random()*Math.PI*2;c.nor[E*3]=Math.cos(N),c.nor[E*3+1]=Math.sin(N)}}const B=new Float32Array(g*3),ae=new Float32Array(g*3),oe=new Float32Array(g*3),ie=new Float32Array(g),X=new Float32Array(g*3);for(let o=0;o<g;o++){ie[o]=14+Math.random()*26;for(let k=0;k<3;k++)X[o*3+k]=Math.random()}if(ae.set(c.nor),s)B.set(c.pos);else for(let o=0;o<g*3;o++)B[o]=(Math.random()-.5)*6;const $=(o,k,L,E=3)=>{const D=n.createBuffer(),N=n.getAttribLocation(f,o);return n.bindBuffer(n.ARRAY_BUFFER,D),n.bufferData(n.ARRAY_BUFFER,k,L),n.enableVertexAttribArray(N),n.vertexAttribPointer(N,E,n.FLOAT,!1,0,0),D},_e=$("aPos",B,n.DYNAMIC_DRAW);$("aNor",ae,n.STATIC_DRAW),$("aSeed",X,n.STATIC_DRAW),$("aKind",S,n.STATIC_DRAW,1),$("aArm",I,n.STATIC_DRAW);const w=o=>n.getUniformLocation(f,o),V=w("uCenter"),G=w("uScale"),Q=w("uSize"),be=w("uTime"),Oe=w("uBody"),Ue=w("uHead"),De=w("uRoll"),Ie=w("uPointer"),Be=w("uRipple"),qe=w("uLevel"),We=w("uMouth"),Ye=w("uHaloStyle"),a=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(w),r=w("uOcc"),u=w("uOccOn"),i=w("uHug"),C=w("uHugOn"),P=w("uHugFlow");let z=0;const _=w("uHugGain"),ce=w("uPx"),Se=w("uDpr"),ke=w("uDensity"),Z=Object.keys(lt),Ae=Z.map(o=>w(lt[o])),ee=Z.map(()=>0);n.disable(n.DEPTH_TEST),n.enable(n.BLEND),n.blendFunc(n.ONE,n.ONE_MINUS_SRC_ALPHA),n.clearColor(0,0,0,0);let se="idle",W={width:0,height:0,cx:0,cy:0,unit:100},fe=1,Te=0,je=0,Ee=0,Re=0,ue=1,Ce=0,He=0,Ge=0,Ke=0,Xe=0,Ve=100,et=0,Pe=0;const Lt=o=>{const k=Math.exp(-o*7),L=c.pos;for(let J=0;J<g;J++){const Me=ie[J]*o;for(let te=J*3,_t=te+3;te<_t;te++){const it=(oe[te]+(L[te]-B[te])*Me)*k;oe[te]=it,B[te]+=it*o}}const E=Math.min(1,o*2.6);Z.forEach((J,Me)=>{ee[Me]+=((se===J?1:0)-ee[Me])*E});const D=ct[se]??ut;je+=(D.yaw-je)*E,Ee+=(D.pitch-Ee)*E,Re+=(D.roll-Re)*E,ue+=(D.follow-ue)*E;const N=se==="voice"?de(p.current,0,1):0;Pe+=(N-Pe)*Math.min(1,o*(N>Pe?20:6));const{x:q,y:K,on:Y}=d.current,re=t.getBoundingClientRect(),U=(q-re.left-W.cx)/W.unit,ze=-(K-re.top-W.cy)/W.unit;if(Xe+=((Y?1:0)-Xe)*Math.min(1,o*5),Y){const J=Math.min(1,o*12);Ge+=(U-Ge)*J,Ke+=(ze-Ke)*J}const ot=Math.min(1,o*3);Ce+=((Y?de(U/3.5,-1,1):0)-Ce)*ot,He+=((Y?de(-ze/3,-1,1):0)-He)*ot,Ve+=o},Nt=()=>{const o=x==null?void 0:x.current;o&&(W.cx=o.x,W.cy=o.y,W.unit=Math.max(1,o.u));const{width:k,height:L,cx:E,cy:D,unit:N}=W;n.uniform2f(V,E/k*2-1,1-D/L*2),n.uniform2f(G,N*2/k,N*2/L),n.uniform1f(Q,Math.max(1,N*.0052)*fe),n.uniform1f(ce,1/N),n.uniform1f(Se,fe),n.uniform1f(ke,de((N/150)**.9,.16,1));const q=Y=>(Y-E)/N,K=Y=>-(Y-D)/N;if(!o){for(const Y of a)n.uniform4f(Y,0,0,0,0);n.uniform2f(u,0,0),n.uniform3f(C,0,0,0),n.uniform3f(P,0,0,14/N);return}["r","l"].forEach((Y,re)=>{const U=ze=>o[Y+ze]??0;n.uniform4f(a[re],q(U("Hx")),K(U("Hy")),U("Reach"),U("Bend")),n.uniform4f(a[2+re],q(U("Ex")),K(U("Ey")),U("Line"),U("Ring")),n.uniform4f(a[4+re],U("Dust"),U("Warm"),U("Occlude"),0),n.uniform4f(a[6+re],q(U("RectL")),K(U("RectT")),q(U("RectR")),K(U("RectB")))}),n.uniform4f(r,q(o.occL),K(o.occT),q(o.occR),K(o.occB)),n.uniform2f(u,o.occOn,o.occInset/N),n.uniform4f(i,q(o.hugL),K(o.hugT),q(o.hugR),K(o.hugB)),n.uniform3f(C,o.hug,o.hugScan,K(o.hugScanY)),n.uniform3f(P,o.hugFlow??0,z,(o.hugRad??14)/N),n.uniform1f(_,nn)},me=()=>{if(!W.width)return;n.clear(n.COLOR_BUFFER_BIT),Nt(),n.uniform1f(be,Te);const o=x==null?void 0:x.current;n.uniform2f(Ue,je+Ce*.5*ue+((o==null?void 0:o.yaw)??0),Ee+He*.24*ue+((o==null?void 0:o.pitch)??0)),n.uniform2f(Oe,Ce*.12*ue+Math.sin(Te*.4)*.05,He*.05*ue+Math.sin(Te*.31)*.02),n.uniform1f(De,Re+((o==null?void 0:o.roll)??0)),n.uniform1f(qe,Pe);const k=R==null?void 0:R.current;n.uniform2f(We,k?de(k.open,0,1):-1,k?k.wide:1),n.uniform3f(Ie,Ge,Ke,Xe),n.uniform2f(Be,Ve,et),Ae.forEach((L,E)=>n.uniform1f(L,ee[E])),n.bindBuffer(n.ARRAY_BUFFER,_e),n.bufferSubData(n.ARRAY_BUFFER,0,B),n.drawArrays(n.POINTS,0,g)};let pe=0,Je=0;const tt=o=>{var L;const k=Math.min(.033,(o-Je)/1e3);Je=o,Te+=k,z+=k*de(((L=x==null?void 0:x.current)==null?void 0:L.hugFlow)??0,0,1),Lt(k),me(),pe=requestAnimationFrame(tt)},Ft=()=>{pe||s||(Je=performance.now(),pe=requestAnimationFrame(tt))},nt=()=>{cancelAnimationFrame(pe),pe=0},at=new IntersectionObserver(([o])=>o.isIntersecting?Ft():nt());return at.observe(t),{setState(o){if(se=o,!s)return;Z.forEach((L,E)=>ee[E]=o===L?1:0);const k=ct[o]??ut;je=k.yaw,Ee=k.pitch,Re=k.roll,me()},setHaloStyle(o){n.uniform1f(Ye,o),s&&me()},ripple(o){s||(Ve=0,et=o)},refresh(){me()},pulse(){if(s)return;const o=c.nor;for(let k=0;k<g;k++){const L=.5+Math.random()*1.1;for(let E=k*3,D=E+3;E<D;E++)oe[E]+=o[E]*L}},setFrame(o,k,L,E,D){fe=Math.min(window.devicePixelRatio||1,2);const N=Math.max(1,Math.round(o*fe)),q=Math.max(1,Math.round(k*fe));(t.width!==N||t.height!==q)&&(t.width=N,t.height=q,n.viewport(0,0,N,q)),W={width:o,height:k,cx:L,cy:E,unit:D},s&&me()},destroy(){nt(),at.disconnect()}}}const Mt="(prefers-reduced-motion: reduce)";function rn(t){const s=window.matchMedia(Mt);return s.addEventListener("change",t),()=>s.removeEventListener("change",t)}function ln(){return y.useSyncExternalStore(rn,()=>window.matchMedia(Mt).matches,()=>!1)}const cn=2.25;function un({state:t="idle",level:s,followCursor:d=!0,className:p,density:x}){const R=y.useRef(null),b=y.useRef(null),n=y.useRef(null),A=y.useRef({x:0,y:0,on:!1}),j=y.useRef(0),f=ln();y.useEffect(()=>{const m=R.current,M=b.current;if(!m||!M)return;const v=sn(m,{reduced:f,pointer:A,level:j,density:x});if(!v)return;n.current=v,v.setState(t);const H=()=>{const g=m.getBoundingClientRect(),F=M.getBoundingClientRect();!g.width||!g.height||v.setFrame(g.width,g.height,F.left-g.left+F.width/2,F.top-g.top+F.height/2,F.height/cn)},O=new ResizeObserver(H);return O.observe(m),O.observe(M),H(),()=>{O.disconnect(),v.destroy(),n.current=null}},[f,x]),y.useEffect(()=>{var m;(m=n.current)==null||m.setState(t)},[t,f]),y.useEffect(()=>{if(t!=="voice"){j.current=0;return}if(s!==void 0){j.current=s;return}let m=0;const M=performance.now(),v=H=>{const O=(H-M)/1e3,g=Math.max(0,Math.sin(O*1.3))**.4,F=.5+.5*Math.sin(O*17+Math.sin(O*5.3)*2);j.current=.12+.55*g*F,m=requestAnimationFrame(v)};return m=requestAnimationFrame(v),()=>cancelAnimationFrame(m)},[t,s]);const T=d&&t==="idle";return y.useEffect(()=>{T||(A.current={...A.current,on:!1})},[T]),e.jsx("div",{className:`overflow-hidden bg-black ${p??"relative h-[560px] w-full"}`,onPointerMove:m=>{m.pointerType!=="touch"&&(A.current={x:m.clientX,y:m.clientY,on:T})},onPointerLeave:()=>{A.current={...A.current,on:!1}},children:e.jsxs("div",{className:"relative h-full w-full",children:[e.jsx("canvas",{ref:R,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),e.jsx("div",{className:"absolute inset-0 grid place-items-center",children:e.jsx("div",{ref:b,className:"h-[80%] w-full"})})]})})}const ht="ws-agent-thread",we=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},xe=()=>Math.random().toString(36).slice(2,10),Fe=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,ft="ws-jarvis-voice",mt=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),pt=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var bt;const gt=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((bt=navigator.mediaDevices)!=null&&bt.getUserMedia),dn="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",hn="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",yt="I couldn't find a microphone on this device.",fn={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function xt(t,s){const d=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":we(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(s)}),p=await d.json().catch(()=>({}));if(d.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!d.ok&&!p.reply)throw new Error(p.message||"Something went wrong. Try again.");return p}const mn={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function pn({config:t}){const[s,d]=y.useState(!1),[p,x]=y.useState(!1),[R,b]=y.useState(""),[n,A]=y.useState(!1),[j,f]=y.useState("idle"),[T,m]=y.useState(()=>{try{return JSON.parse(sessionStorage.getItem(ht)||"[]")}catch{return[]}}),M=y.useRef(null),v=y.useRef(null),H=y.useRef(null),O=Ut(),[g,F]=y.useState(()=>{try{return localStorage.getItem(ft)==="1"}catch{return!1}}),[l,h]=y.useState("off"),c=l==="listening"||l==="asking",S=y.useRef(null),I=y.useRef(null),B=!!t.transcribeUrl&&gt&&(pt||!Fe),ae=B||!!Fe,oe=y.useRef(null),ie=y.useRef(!1),X=y.useCallback(()=>{var a,r;(a=oe.current)==null||a.pause(),oe.current=null;try{(r=window.speechSynthesis)==null||r.cancel()}catch{}},[]),$=y.useCallback(async a=>{const r=a.replace(/\s+/g," ").trim().slice(0,900);if(!r)return;X();const u=()=>f(i=>i==="speaking"?"idle":i);f("speaking");try{if(t.speakUrl&&t.voice){const P=await fetch(t.speakUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":we(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:r})});if(P.status===200){const z=URL.createObjectURL(await P.blob()),_=new Audio(z);oe.current=_,_.onended=()=>{URL.revokeObjectURL(z),u()},_.onerror=u,await _.play();return}}if(!window.speechSynthesis){u();return}const i=new SpeechSynthesisUtterance(r);i.rate=1.04;const C=window.speechSynthesis.getVoices().find(P=>/en[-_]US/i.test(P.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(P.name));C&&(i.voice=C),i.onend=u,i.onerror=u,window.speechSynthesis.speak(i)}catch{u()}},[t.speakUrl,t.voice,X]),_e=()=>F(a=>{const r=!a;try{localStorage.setItem(ft,r?"1":"0")}catch{}return r||(X(),f("idle")),r});y.useEffect(()=>{try{sessionStorage.setItem(ht,JSON.stringify(T.slice(-30)))}catch{}},[T]),y.useEffect(()=>{var a;(a=M.current)==null||a.scrollTo({top:M.current.scrollHeight,behavior:O?"auto":"smooth"})},[T,n,O]),y.useEffect(()=>{const a=u=>{(u.metaKey||u.ctrlKey)&&!u.shiftKey&&u.key.toLowerCase()==="j"?(u.preventDefault(),d(i=>!i)):u.key==="Escape"&&s&&d(!1)};window.addEventListener("keydown",a);const r=()=>d(!0);return window.addEventListener("ws-agent-open",r),()=>{window.removeEventListener("keydown",a),window.removeEventListener("ws-agent-open",r)}},[s]),y.useEffect(()=>{if(s){x(!0);try{localStorage.setItem("ws-jarvis-met","1")}catch{}requestAnimationFrame(()=>{var a;return(a=v.current)==null?void 0:a.focus()})}else X(),Q(!0)},[s,X]);const w=(a,r)=>{H.current&&clearTimeout(H.current),f(a),H.current=setTimeout(()=>f("idle"),r)},V=async(a,r="ask")=>{if(n)return;const u=a.trim();if(!(r==="ask"&&!u)){m(i=>[...i,{id:xe(),from:"me",text:r==="brief"?"What needs my attention?":u}]),b(""),A(!0),H.current&&clearTimeout(H.current),f(r==="brief"||/attention|brief|focus|today|priorit/i.test(u)?"analyse":/email|draft|write/i.test(u)?"review":"thinking");try{const i=r==="brief"?await xt(t.briefUrl,{}):await xt(t.askUrl,{message:u}),C={id:xe(),from:"agent",text:String(i.reply||"")},P=i.type==="brief"?{...C,type:"brief",sections:i.sections||[]}:i.type==="draft"?{...C,type:"draft",draft:i.draft}:i.type==="task"?{...C,type:"task",task:i.task}:i.type==="action"&&i.proposal?{...C,type:"action",proposal:i.proposal}:{...C,type:i.type==="error"?"error":"answer"};m(z=>[...z,P]),(g||ie.current)&&i.type!=="error"&&P.text?$(P.text):w(i.type==="error"?"error":"speaking",i.type==="error"?2600:2400),ie.current=!1}catch(i){m(C=>[...C,{id:xe(),from:"agent",type:"error",text:i instanceof Error?i.message:"Something went wrong."}]),w("error",2600)}finally{A(!1)}}},G=(a,r="error")=>m(u=>[...u,{id:xe(),from:"agent",type:r,text:a}]),Q=(a=!1)=>{var u;const r=I.current;if(r){if(r.timers.forEach(i=>clearTimeout(i)),a&&(r.rec.ondataavailable=null),r.rec.state!=="inactive")try{r.rec.stop()}catch{}r.stream.getTracks().forEach(i=>i.stop()),(u=r.ctx)==null||u.close().catch(()=>{}),I.current=null,a&&(h("off"),f("idle"))}if(S.current){const i=S.current;S.current=null;try{a?i.abort():i.stop()}catch{}a&&(h("off"),f("idle"))}},be=()=>{Q(!0),h("blocked"),G(pt?dn:hn),w("error",2600),setTimeout(()=>h(a=>a==="blocked"?"off":a),6e3)},Oe=async a=>{if(!a.size){h("off"),f("idle");return}h("transcribing"),f("thinking");try{const r=new FormData,u=a.type.includes("webm")?"webm":a.type.includes("ogg")?"ogg":"m4a";r.append("audio",a,"jarvis."+u),r.append("language",(navigator.language||"en").slice(0,2));const i=await fetch(t.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":we(),"X-Requested-With":"XMLHttpRequest"},body:r}),C=await i.json().catch(()=>({}));if(h("off"),!i.ok){G(C.message||"I couldn't make out the recording. Try again, or type it."),w("error",2600);return}const P=String(C.text||"").trim();if(!P){G("I didn't catch anything. Tap the mic and try again, a little closer.","answer"),f("idle");return}ie.current=!0,V(P)}catch{h("off"),G("I couldn't reach the server to transcribe that. Check the connection and try again."),w("error",2600)}},Ue=async()=>{h("asking"),f("voice");let a;try{a=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(z){const _=z==null?void 0:z.name;_==="NotAllowedError"||_==="SecurityError"?be():(h("off"),G(_==="NotFoundError"?yt:"The microphone didn't start. Close other apps using it and try again."),w("error",2600));return}const r=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(z=>{var _;return(_=MediaRecorder.isTypeSupported)==null?void 0:_.call(MediaRecorder,z)});let u;try{u=r?new MediaRecorder(a,{mimeType:r}):new MediaRecorder(a)}catch{a.getTracks().forEach(z=>z.stop()),h("off"),G("This browser can't record audio. Type your message instead."),w("error",2600);return}const i=[];u.ondataavailable=z=>{var _;(_=z.data)!=null&&_.size&&i.push(z.data)},u.onstop=()=>{u.ondataavailable&&Oe(new Blob(i,{type:u.mimeType||r||"audio/mp4"}))};const C=[window.setTimeout(()=>Q(),3e4)],P={rec:u,stream:a,timers:C};I.current=P;try{const z=window.AudioContext||window.webkitAudioContext,_=new z;P.ctx=_;const ce=_.createAnalyser();ce.fftSize=1024,_.createMediaStreamSource(a).connect(ce);const Se=new Uint8Array(ce.fftSize);let ke=!1,Z=0;const Ae=()=>{if(I.current!==P)return;ce.getByteTimeDomainData(Se);let ee=0;for(const W of Se)ee=Math.max(ee,Math.abs(W-128));const se=performance.now();if(ee>18)ke=!0,Z=se;else if(ke&&se-Z>1600){Q();return}C.push(window.setTimeout(Ae,120))};Z=performance.now(),Ae()}catch{}u.start(),h("listening")},De=()=>{if(l==="transcribing"||l==="asking")return;if(c){Q();return}if(X(),B){Ue();return}if(!Fe)return;const a=new Fe;a.lang=navigator.language||"en-US",a.interimResults=!0,a.continuous=!1;let r="",u=!1;a.onresult=i=>{r=Array.from(i.results).map(C=>{var P;return((P=C[0])==null?void 0:P.transcript)??""}).join(" ").trim(),b(r)},a.onerror=i=>{if(u=!0,S.current=null,i.error==="not-allowed"||i.error==="service-not-allowed"){be();return}h("off"),f("idle"),i.error==="audio-capture"?G(yt):i.error==="network"&&G("Speech recognition needs a connection. Try again, or type it.")},a.onend=()=>{S.current=null,!u&&(h("off"),r?(ie.current=!0,V(r)):f("idle"))},S.current=a,h("listening"),f("voice"),window.setTimeout(()=>{S.current===a&&!r&&(u=!0,Q(!0),G(t.transcribeUrl&&gt?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer"))},12e3);try{a.start()}catch{S.current=null,h("off"),f("idle")}},Ie=a=>{b(a),!n&&(H.current&&clearTimeout(H.current),f(a.trim()?"listening":"idle"))},Be=async(a,r)=>{var u;if(!t.actUrl)return"Changes aren't available here.";f("thinking");try{const i=await fetch(t.actUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":we(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({action:a.proposal.action,organization_id:a.proposal.organization_id,fields:r})}),C=await i.json().catch(()=>({}));return i.ok?(m(P=>P.map(z=>z.id===a.id?{...z,done:{ok:!0,message:C.message,url:C.url}}:z)),w("speaking",1800),g&&$(C.message),null):(w("error",2400),(C.errors?(u=Object.values(C.errors)[0])==null?void 0:u[0]:null)||C.message||"That didn't save. Check the details and try again.")}catch{return w("error",2400),"I couldn't reach the CRM. Check the connection and try again."}},qe=async a=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":we(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:a.task.title,due:a.task.due,organization_id:a.task.organization_id})})).ok)throw new Error;m(u=>u.map(i=>i.id===a.id?{...i,done:"added"}:i)),w("speaking",1200)}catch{m(r=>[...r,{id:xe(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),w("error",2600)}},We=a=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(a.lead_url,location.origin).pathname,to:a.to,subject:a.subject,body:a.body}))}catch{}location.assign(a.lead_url+"#agent-draft")},Ye=[{label:"What needs my attention?",act:()=>V("","brief")},{label:"Draft a follow-up email…",act:()=>{var a;b("Draft a follow-up email to "),(a=v.current)==null||a.focus()}},{label:"Which deals went quiet?",act:()=>V("Which deals went quiet this week?")},{label:"Log a call…",act:()=>{var a;b("Log a call with "),(a=v.current)==null||a.focus()}},{label:"Remind me to…",act:()=>{var a;b("Remind me tomorrow to "),(a=v.current)==null||a.focus()}}];return e.jsxs(e.Fragment,{children:[e.jsx(Dt,{children:!s&&e.jsxs(st.button,{type:"button",className:"ws-agent-fab",onClick:()=>d(!0),"aria-label":`Open Jarvis (${mt?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${mt?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[e.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),e.jsx(Bt,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),p&&e.jsxs(st.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!s,initial:!1,animate:s?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:s?"visible":"hidden"},children:[e.jsxs("div",{className:"ws-agent-stage",children:[s&&e.jsx(un,{state:j,density:16e3,className:"absolute inset-0"}),e.jsxs("header",{className:"ws-agent-head",children:[e.jsxs("div",{children:[e.jsx("b",{children:"Jarvis"}),e.jsxs("span",{"aria-live":"polite",children:[e.jsx("i",{className:"ws-agent-dot is-"+(l==="blocked"?"error":j)}),fn[l]||(mn[j]??"Working")]})]}),e.jsxs("div",{className:"ws-agent-headbtns",children:[e.jsx("button",{type:"button",onClick:_e,"aria-pressed":g,"aria-label":g?"Stop reading replies aloud":"Read replies aloud",title:g?"Voice on":"Voice off",children:g?e.jsx(Vt,{size:16}):e.jsx(Jt,{size:16})}),e.jsx("button",{type:"button",onClick:()=>d(!1),"aria-label":"Close Jarvis",children:e.jsx(St,{size:16})})]})]})]}),e.jsxs("div",{className:"ws-agent-thread",ref:M,children:[!T.length&&e.jsxs("div",{className:"ws-agent-hello",children:[e.jsxs("p",{children:[e.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],", I'm Jarvis."]}),` I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead's history, draft emails for you to review, and set up changes (new leads, contacts, deals, notes, logged calls, follow-ups) that you confirm.`]}),!t.aiReady&&e.jsx("p",{className:"ws-agent-note",children:"Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI."}),ae&&e.jsx("p",{className:"ws-agent-note",children:"Tap the mic to talk to me; turn on the speaker to hear replies."}),e.jsx("p",{className:"ws-agent-note",children:"Nothing is saved until you press Confirm. I never send, delete or spend anything."})]}),T.map(a=>e.jsx("div",{className:"ws-agent-msg is-"+a.from+("type"in a?" is-"+a.type:""),children:a.from==="me"?e.jsx("p",{children:a.text}):e.jsx(gn,{message:a,onDraft:r=>V(`Draft a follow-up email to ${r}`),onOpenDraft:We,onAddTask:qe,onSkipTask:r=>m(u=>u.map(i=>i.id===r?{...i,done:"skipped"}:i)),onConfirm:Be,onCancel:r=>m(u=>u.map(i=>i.id===r?{...i,done:{ok:!1,message:"Cancelled. Nothing was changed."}}:i))})},a.id)),n&&e.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[e.jsx("span",{}),e.jsx("span",{}),e.jsx("span",{})]})]}),e.jsxs("div",{className:"ws-agent-chips",children:[Ye.map(a=>e.jsx("button",{type:"button",onClick:a.act,disabled:n,children:a.label},a.label)),!!T.length&&e.jsx("button",{type:"button",onClick:()=>{m([]),f("idle")},disabled:n,children:"Clear"})]}),e.jsxs("form",{className:"ws-agent-input",onSubmit:a=>{a.preventDefault(),V(R)},children:[e.jsx("textarea",{ref:v,rows:1,value:R,maxLength:2e3,placeholder:l==="listening"?"Listening… tap ■ when you're done":l==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:a=>Ie(a.target.value),onBlur:()=>{!n&&j==="listening"&&f("idle")},onKeyDown:a=>{a.key==="Enter"&&!a.shiftKey&&(a.preventDefault(),V(R))}}),ae&&e.jsx("button",{type:"button",className:"ws-agent-mic"+(c?" is-on":"")+(l==="transcribing"?" is-busy":"")+(l==="blocked"?" is-blocked":""),onClick:De,disabled:n||l==="transcribing","aria-pressed":c,"aria-label":c?"Stop listening":l==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:c?e.jsx(Xt,{size:14}):l==="blocked"?e.jsx(Yt,{size:16}):e.jsx(Gt,{size:16})}),e.jsx("button",{type:"submit",disabled:n||!R.trim(),"aria-label":"Send to Jarvis",children:e.jsx(It,{size:16})})]})]})]})}function gn({message:t,onDraft:s,onOpenDraft:d,onAddTask:p,onSkipTask:x,onConfirm:R,onCancel:b}){const[n,A]=y.useState(t.type==="draft"?t.draft.subject:""),[j,f]=y.useState(t.type==="draft"?t.draft.body:""),[T,m]=y.useState(!1),[M,v]=y.useState(()=>t.type==="action"?Object.fromEntries(t.proposal.fields.map(l=>[l.name,String(l.value??"")])):{}),[H,O]=y.useState(!1),[g,F]=y.useState(null);if(t.type==="action"){const l=t.proposal,h=l.fields.filter(c=>c.required&&!String(M[c.name]??"").trim()).map(c=>c.label);return t.done?e.jsxs("div",{className:"ws-agent-task",children:[e.jsx("p",{children:t.text}),e.jsxs("div",{className:"ws-agent-taskcard"+(t.done.ok?" is-done":" is-cancelled"),children:[t.done.ok?e.jsx(rt,{size:15}):e.jsx(St,{size:15}),e.jsxs("div",{children:[e.jsxs("b",{children:[l.title,l.lead?" · "+l.lead:""]}),e.jsx("small",{children:t.done.message})]})]}),t.done.ok&&t.done.url&&e.jsx("div",{className:"ws-agent-actions",children:e.jsxs("a",{className:"is-link",href:t.done.url,children:["Open",e.jsx($e,{size:14})]})})]}):e.jsxs("form",{className:"ws-agent-act",onSubmit:async c=>{c.preventDefault(),!(H||h.length)&&(O(!0),F(null),F(await R(t,M)),O(!1))},children:[e.jsx("p",{children:t.text}),e.jsxs("div",{className:"ws-agent-mail",children:[e.jsxs("div",{children:[e.jsx("span",{children:"Change"}),e.jsx("b",{children:l.title}),l.lead&&(l.lead_url?e.jsx("a",{href:l.lead_url,children:l.lead}):e.jsx("em",{children:l.lead}))]}),l.fields.map(c=>e.jsxs("label",{className:c.type==="textarea"?"is-wide":"",children:[e.jsxs("span",{children:[c.label,c.required?" *":""]}),c.type==="select"?e.jsx("select",{value:M[c.name]??"",onChange:S=>v(I=>({...I,[c.name]:S.target.value})),children:(c.options??[]).map(S=>e.jsx("option",{value:String(S.value),children:S.label},String(S.value)))}):c.type==="textarea"?e.jsx("textarea",{rows:3,value:M[c.name]??"",maxLength:5e3,onChange:S=>v(I=>({...I,[c.name]:S.target.value}))}):e.jsx("input",{type:c.type,inputMode:c.type==="number"?"decimal":void 0,min:c.type==="number"?0:void 0,step:c.type==="number"?"any":void 0,value:M[c.name]??"",maxLength:255,onChange:S=>v(I=>({...I,[c.name]:S.target.value}))})]},c.name))]}),g&&e.jsx("p",{className:"ws-agent-problem",role:"alert",children:g}),e.jsxs("div",{className:"ws-agent-actions",children:[e.jsx("button",{type:"submit",className:"is-primary",disabled:H||!!h.length,title:h.length?"Fill in: "+h.join(", "):void 0,children:H?"Saving…":"Confirm"}),e.jsx("button",{type:"button",onClick:()=>b(t.id),disabled:H,children:"Cancel"})]})]})}if(t.type==="brief")return e.jsxs("div",{className:"ws-agent-brief",children:[e.jsx("p",{children:t.text}),t.sections.map(l=>e.jsxs("section",{children:[e.jsxs("h4",{children:[l.title," ",e.jsx("small",{children:l.items.length})]}),e.jsx("ul",{children:l.items.map((h,c)=>e.jsxs("li",{className:h.url?"":"is-plain",children:[h.url?e.jsxs("a",{href:h.url,children:[e.jsx("b",{children:h.title}),e.jsx("small",{children:h.detail})]}):e.jsxs("div",{children:[e.jsx("b",{children:h.title}),e.jsx("small",{children:h.detail})]}),h.lead_id&&e.jsx("button",{type:"button",onClick:()=>s(h.title),title:"Draft a follow-up email",children:e.jsx(qt,{size:13})}),h.url&&e.jsx($e,{size:13,"aria-hidden":"true"})]},c))})]},l.key))]});if(t.type==="draft"){const l=t.draft;return e.jsxs("div",{className:"ws-agent-draft",children:[e.jsx("p",{children:t.text}),e.jsxs("div",{className:"ws-agent-mail",children:[e.jsxs("div",{children:[e.jsx("span",{children:"To"}),l.to?e.jsx("b",{children:l.to_name?`${l.to_name} <${l.to}>`:l.to}):e.jsxs("em",{children:["No email on file for ",l.lead]})]}),e.jsxs("label",{children:[e.jsx("span",{children:"Subject"}),e.jsx("input",{value:n,onChange:h=>A(h.target.value),maxLength:255})]}),e.jsx("textarea",{value:j,onChange:h=>f(h.target.value),rows:8,"aria-label":"Email body"})]}),e.jsxs("div",{className:"ws-agent-actions",children:[e.jsxs("button",{type:"button",className:"is-primary",onClick:()=>d({...l,subject:n,body:j}),children:["Review & send from lead",e.jsx($e,{size:14})]}),e.jsxs("button",{type:"button",onClick:()=>{var h;(h=navigator.clipboard)==null||h.writeText(`Subject: ${n}

${j}`),m(!0),setTimeout(()=>m(!1),1600)},children:[T?e.jsx(rt,{size:14}):e.jsx(Wt,{size:14}),T?"Copied":"Copy"]})]})]})}if(t.type==="task"){const l=t.task;return e.jsxs("div",{className:"ws-agent-task",children:[e.jsx("p",{children:t.text}),e.jsxs("div",{className:"ws-agent-taskcard",children:[e.jsx(Kt,{size:15}),e.jsxs("div",{children:[e.jsx("b",{children:l.title}),e.jsx("small",{children:[l.due?"Due "+new Date(l.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",l.lead].filter(Boolean).join(" · ")})]})]}),t.done?e.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):e.jsxs("div",{className:"ws-agent-actions",children:[e.jsx("button",{type:"button",className:"is-primary",onClick:()=>p(t),children:"Add task"}),e.jsx("button",{type:"button",onClick:()=>x(t.id),children:"Not now"})]})]})}return e.jsx("p",{children:t.text})}const wt=document.getElementById("ws-agent"),vt=document.getElementById("ws-agent-config");wt&&vt&&Ot.createRoot(wt).render(e.jsx(pn,{config:JSON.parse(vt.textContent||"{}")}));
